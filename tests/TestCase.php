<?php

namespace Isapp\LanguageRegistry\Tests;

use Illuminate\Foundation\Application;
use Isapp\LanguageRegistry\Data\SettingsData;
use Isapp\LanguageRegistry\Registry;
use Isapp\LanguageRegistry\ServiceProvider;
use Isapp\LanguageRegistry\Tests\Support\MemorySettingsRepository;
use ReflectionProperty;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Statamic;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

/**
 * A Statamic site with uk at `/` and ru under `/ru`. The addon settings live in a
 * MemorySettingsRepository; changeSettings() changes them in a test.
 * Content is built per test (Concerns\BuildsLanguageContent): the stache writes to
 * tests/__fixtures__/dev-null and the directory goes after each test.
 */
abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * A site discovers spatie/laravel-data by itself; the test application does not.
     *
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app)
    {
        return [LaravelDataServiceProvider::class, ...parent::getPackageProviders($app)];
    }

    /**
     * Statamic keeps the web routes of addons in a static list. Without a reset, the
     * route of an addon that one test loads (pecotamic/sitemap) stays in later tests.
     */
    protected function setUp(): void
    {
        (new ReflectionProperty(Statamic::class, 'webRoutes'))->setValue(null, []);

        parent::setUp();
    }

    /**
     * The addon settings of the test site, as the settings page stores them.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return [
            'languages' => [
                ['key' => 'uk', 'name' => 'Українська', 'label' => 'UA', 'prefix' => '', 'locale' => 'uk', 'hreflang' => 'uk', 'og' => 'uk_UA'],
                ['key' => 'ru', 'name' => 'Русский', 'label' => 'RU', 'prefix' => 'ru', 'locale' => 'ru', 'hreflang' => 'ru', 'og' => 'ru_RU'],
            ],
            'collection_pairs' => [
                ['base' => 'pages', 'language' => 'ru', 'twin' => 'pages_ru'],
                ['base' => 'cases', 'language' => 'ru', 'twin' => null],
            ],
            'navigation_pairs' => [['base' => 'main', 'language' => 'ru']],
            'global_pairs' => [['base' => 'site_settings', 'language' => 'ru']],
            'tagged_collections' => ['reviews'],
            'shared_collections' => [],
        ];
    }

    /**
     * The registry of settings().
     */
    protected function registry(): SettingsData
    {
        return $this->app->make(Registry::class)->fromSettings(static::settings());
    }

    /**
     * The id of the addon, the key of its settings.
     */
    protected function addonId(): string
    {
        return 'isapp/statamic-language-registry';
    }

    /**
     * Saves changed settings without events and forgets the cached settings and the
     * scoped registry.
     *
     * @param  array<string, mixed>  $changes
     */
    protected function changeSettings(array $changes): void
    {
        $repository = $this->app->make(SettingsRepository::class);
        $repository->stored[$this->addonId()] = [...($repository->stored[$this->addonId()] ?? []), ...$changes];

        $this->app->make(Registry::class)->forget();
        $this->app->forgetScopedInstances();
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $fixtures = __DIR__.'/__fixtures__';

        $app->instance(SettingsRepository::class, new MemorySettingsRepository([$this->addonId() => static::settings()]));
        $app['config']->set('statamic.system.blueprints_path', $fixtures.'/blueprints');
        $app['config']->set('statamic.editions.pro', false);
        $app['config']->set('view.paths', [$fixtures.'/views', ...$app['config']->get('view.paths', [])]);
        $app['config']->set('app.url', 'http://localhost');
    }
}
