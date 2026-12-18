<?php

namespace Isapp\LanguageRegistry\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Isapp\LanguageRegistry\Enums\StatamicRoute;
use Isapp\LanguageRegistry\Languages;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the language of the request from its path: `/ru` and `/ru/…` are ru (for a
 * language with the prefix `ru`), every other path is the default language. The path
 * decides, not the entry, so a 404 under `/ru/` renders in ru too.
 *
 * Two requests post to a path outside any prefix, so their path says nothing:
 * - A form POST (`/!/forms/{form}`): its hidden `language` field decides, so the
 *   validation messages come back in the visitor's language. An unknown value is ignored.
 * - The nocache request of static caching (`/!/nocache`): the path of its posted `url`
 *   decides, so the nocache regions render in the language of the page.
 *
 * It sets Languages::current() and the Laravel locale. It does nothing when the
 * `statamic_web` toggle is off. The ServiceProvider puts it in
 * `statamic.web` right AFTER Statamic's Localize middleware, because Localize sets the
 * locale of the single Statamic site, and BEFORE the static cache middleware, which
 * renders the nocache regions of a cached page.
 *
 * @see docs/specs/language-registry.md (FR-2)
 */
class SetLanguage
{
    public function __construct(
        protected readonly Languages $languages,
        private readonly Application $app,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isEnabled()) {
            return $next($request);
        }

        $language = $this->languages->fromPath($this->pathOf($request));
        $posted = $request->isMethod('GET') || $request->isMethod('HEAD') ? null : $request->input('language');

        if (is_string($posted) && $this->languages->isKnown($posted)) {
            $language = $posted;
        }

        $this->languages->setCurrent($language);
        $this->app->setLocale($this->languages->language($language)->locale ?? $language);

        return $next($request);
    }

    /**
     * The `statamic_web` toggle of the settings page, read on each request.
     */
    protected function isEnabled(): bool
    {
        return $this->languages->settings()->statamicWeb;
    }

    /**
     * The path that tells the language: the path of the posted `url` for the nocache
     * request, else the path of the request.
     */
    private function pathOf(Request $request): string
    {
        $url = $request->input('url');

        if ($request->routeIs(StatamicRoute::Nocache->value) && is_string($url)) {
            return (string) (parse_url($url, PHP_URL_PATH) ?? '/');
        }

        return $request->path();
    }
}
