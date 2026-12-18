<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Tests\Concerns\LoadsSitemapAddon;
use Isapp\LanguageRegistry\Tests\TestCase;
use Pecotamic\Sitemap\SitemapCache;

/**
 * A sitemap view of the application in <view path>/vendor/pecotamic/sitemap wins
 * over the view of this package: docs/specs/language-registry.md, FR-6.
 */
class SitemapViewOverrideTest extends TestCase
{
    use LoadsSitemapAddon;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $this->loadSitemapAddon($app);

        // A view path other than resource_path(): the override is found in every view path.
        $app['config']->set('view.paths', [__DIR__.'/../__fixtures__/override-views', ...$app['config']->get('view.paths')]);
    }

    public function test_the_application_view_wins(): void
    {
        SitemapCache::flush();

        $this->get('/sitemap.xml')->assertOk()->assertSee('<app-override/>', false);
    }
}
