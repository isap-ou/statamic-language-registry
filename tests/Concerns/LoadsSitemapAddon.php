<?php

namespace Isapp\LanguageRegistry\Tests\Concerns;

use Isapp\LanguageRegistry\Sitemap\SitemapEntries;
use Pecotamic\Sitemap\ServiceProvider as SitemapServiceProvider;
use Statamic\Addons\Manifest;

/**
 * Loads pecotamic/sitemap as an installed addon. AddonTestCase puts only this
 * package into the addon manifest, so the sitemap addon is added here.
 */
trait LoadsSitemapAddon
{
    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), SitemapServiceProvider::class];
    }

    protected function loadSitemapAddon($app): void
    {
        $manifest = $app->make(Manifest::class);
        $manifest->manifest = [
            ...$manifest->manifest,
            'pecotamic/sitemap' => [
                'id' => 'pecotamic/sitemap',
                'slug' => null,
                'version' => '2.0.0',
                'namespace' => 'Pecotamic\\Sitemap',
                'autoload' => 'src',
                'provider' => SitemapServiceProvider::class,
            ],
        ];

        $app['config']->set('pecotamic.sitemap.properties', [SitemapEntries::class, 'properties']);
        $app['config']->set('pecotamic.sitemap.include_terms', false);
        $app['config']->set('pecotamic.sitemap.include_collection_terms', false);
    }
}
