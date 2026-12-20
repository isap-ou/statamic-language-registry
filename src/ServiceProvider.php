<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Isapp\LanguageRegistry\Data\SettingsData;
use Isapp\LanguageRegistry\Enums\StatamicRoute;
use Isapp\LanguageRegistry\Http\Middleware\SetLanguage;
use Isapp\LanguageRegistry\Http\Middleware\SetLanguageInWebGroup;
use Isapp\LanguageRegistry\View\ShareGlobals;
use Isapp\LanguageRegistry\View\SitemapAlternates;
use Pecotamic\Sitemap\Generator;
use Statamic\Addons\AddonRepository;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Http\Middleware\Localize;
use Statamic\Providers\AddonServiceProvider;

/**
 * Wires the language registry into a Statamic site.
 *
 * Statamic finds the listeners in src/Listeners, the actions in src/Actions, the tags
 * in src/Tags, the scopes in src/Scopes, the fieldset in resources/fieldsets (namespace
 * `language-registry`), the views and the translations by itself. The settings page
 * (SettingsBlueprint) replaces a config file: Registry reads the saved settings.
 *
 * Bindings: Registry and SettingsBlueprint are singletons (they keep no settings; Registry
 * caches the raw settings in the cache store); SettingsData, Languages, Handles, Translations and ImageAlt are scoped, so each request reads
 * the saved settings once.
 *
 * @see docs/specs/language-registry.md
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The id of the addon: the Composer name of the package.
     */
    private string $addonId = 'isapp/statamic-language-registry';

    /**
     * The view namespace that pecotamic/sitemap renders `sitemap.xml` from.
     */
    private string $sitemapViewNamespace = 'pecotamic/sitemap';

    /**
     * The namespace of resources/views, the same as the namespace of the translations
     * and the fieldset: `language-registry::switcher`.
     */
    protected $viewNamespace = 'language-registry';

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Registry::class, fn ($app): Registry => new Registry(
            $app->make(AddonRepository::class),
            $this->addonId,
            $app->make(Cache::class),
            $app->make(SettingsRepository::class),
            $app->make(Filesystem::class),
        ));
        $this->app->singleton(SettingsBlueprint::class);
        $this->app->scoped(SettingsData::class, fn ($app): SettingsData => $app->make(Registry::class)->settings());

        // One language state per request. It starts from the request path, because a
        // renderer can render a page in-process without middleware.
        // SetLanguage sets it again for a page and for a form POST.
        $this->app->scoped(Languages::class, function ($app): Languages {
            $languages = new Languages($app->make(SettingsData::class));
            $languages->setCurrent($languages->fromPath($app['request']->path()));

            return $languages;
        });
        $this->app->scoped(Handles::class);
        $this->app->scoped(Translations::class);
        $this->app->scoped(ImageAlt::class);
    }

    public function bootAddon(): void
    {
        $this->registerSettingsBlueprint(fn (): array => $this->app->make(SettingsBlueprint::class)->contents());
        $this->pushMiddleware();
        $this->shareGlobals();
        $this->useSitemapView();
    }

    /**
     * Statamic creates the `statamic.web` group just before it runs the addon boot
     * callbacks. SetLanguage goes right after its Localize middleware: after it, because
     * Localize sets the locale of the single site; before the static cache middleware,
     * which renders the nocache regions of a cached page. The place does not depend on
     * what other addons push later.
     *
     * The `web` group gets a subclass at its end: Laravel drops a repeated class, and a
     * Statamic page runs both groups.
     *
     * Statamic's nocache route runs its own Localize as route middleware, after the
     * groups. SetLanguage is added to that route when it matches, so it runs after that
     * Localize.
     *
     * Boot reads no settings: the middleware is always in place and reads its toggle
     * (`statamic_web`, `web`) on each request. A settings read at boot makes Statamic
     * build the settings blueprint at boot of each request and command: its labels get
     * the boot locale, and GlobalSet::all() runs before the tables of a database driver
     * exist (`artisan migrate`). It also misses a change under Octane.
     */
    private function pushMiddleware(): void
    {
        $router = $this->app->make(Router::class);
        $this->insertAfterLocalize($router);

        Event::listen(RouteMatched::class, function (RouteMatched $event): void {
            $route = $event->route;

            if ($route->getName() === StatamicRoute::Nocache->value && ! collect($route->middleware())->containsStrict(SetLanguage::class)) {
                $route->middleware(SetLanguage::class);
                $route->computedMiddleware = null;
            }
        });

        $router->pushMiddlewareToGroup('web', SetLanguageInWebGroup::class);
    }

    private function insertAfterLocalize(Router $router): void
    {
        $group = collect($router->getMiddlewareGroups()['statamic.web'] ?? [])->values();

        if ($group->containsStrict(SetLanguage::class)) {
            return;
        }

        $localize = $group->search(Localize::class, strict: true);

        $group = $localize === false
            ? $group->push(SetLanguage::class)
            : $group->splice(0, $localize + 1)->push(SetLanguage::class)->merge($group);

        $router->middlewareGroup('statamic.web', $group->values()->all());
    }

    /**
     * Every view gets the global sets of `share_globals` (View\ShareGlobals).
     */
    private function shareGlobals(): void
    {
        View::composer('*', ShareGlobals::class);
    }

    /**
     * With pecotamic/sitemap installed, its `sitemap` view comes from this package and
     * lists the hreflang alternates. An override of the application in
     * <view path>/vendor/pecotamic/sitemap stays first.
     */
    private function useSitemapView(): void
    {
        // pecotamic adds its own paths with addNamespace(), after or before this
        // provider boots. Both orders keep the prepended paths first.
        if (! class_exists(Generator::class)) {
            return;
        }

        View::prependNamespace($this->sitemapViewNamespace, __DIR__.'/../resources/views/pecotamic-sitemap');
        View::composer($this->sitemapViewNamespace.'::sitemap', SitemapAlternates::class);

        // Laravel finds a vendor override under every view path, in the order of
        // `view.paths`. Prepending in reverse keeps that order in front.
        collect((array) config('view.paths', []))
            ->reverse()
            ->map(fn (mixed $viewPath): string => rtrim((string) $viewPath, '/').'/vendor/'.$this->sitemapViewNamespace)
            ->filter(fn (string $override): bool => is_dir($override))
            ->each(fn (string $override) => View::prependNamespace($this->sitemapViewNamespace, $override));
    }
}
