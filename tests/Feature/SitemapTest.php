<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Sitemap\SitemapEntries;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\Concerns\LoadsSitemapAddon;
use Isapp\LanguageRegistry\Tests\TestCase;
use Pecotamic\Sitemap\SitemapCache;
use Statamic\Facades\Entry;

/**
 * One /sitemap.xml with the published routable entries and the hreflang alternates
 * of each translated pair: docs/specs/language-registry.md, FR-6.
 */
class SitemapTest extends TestCase
{
    use BuildsLanguageContent;
    use LoadsSitemapAddon;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $this->loadSitemapAddon($app);
    }

    public static function settings(): array
    {
        return [...parent::settings(), 'sitemap_priorities' => [['collection' => ['pages'], 'priority' => 0.8]]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        SitemapCache::flush();
        $this->buildSite();
    }

    public function test_it_lists_every_published_routable_entry_once(): void
    {
        $this->makeCase('cases', 'draft', published: false);

        $expected = Entry::query()
            ->whereIn('collection', ['pages', 'pages_ru', 'cases', 'cases_ru'])
            ->whereStatus('published')
            ->get()
            ->map(fn ($entry): ?string => $entry->absoluteUrl())
            ->filter()
            ->sort()
            ->values()
            ->all();

        $this->assertCount(4, $expected);
        $this->assertSame($expected, $this->locs());
    }

    public function test_a_published_pair_has_alternates_on_both_urls(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);

        $xml = $this->sitemap();

        foreach ([$uk, $ru] as $entry) {
            $block = $this->urlBlock($xml, $entry->absoluteUrl());

            $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="uk" href="'.$uk->absoluteUrl().'" />', $block);
            $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="ru" href="'.$ru->absoluteUrl().'" />', $block);
            $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="x-default" href="'.$uk->absoluteUrl().'" />', $block);
        }
    }

    public function test_every_member_of_a_group_of_three_has_all_alternates(): void
    {
        $this->addBelarusian();
        $group = $this->makeGroup();
        $xml = $this->sitemap();

        foreach ($group as $entry) {
            $block = $this->urlBlock($xml, $entry->absoluteUrl());

            foreach (array_combine(['uk', 'ru', 'be'], $group) as $hreflang => $member) {
                $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="'.$hreflang.'" href="'.$member->absoluteUrl().'" />', $block);
            }
        }
    }

    public function test_the_alternates_take_hreflang_from_the_settings_not_the_key(): void
    {
        $this->changeSettings(['languages' => [
            static::settings()['languages'][0],
            ['key' => 'ru', 'prefix' => 'ru', 'hreflang' => 'ru-UA'],
        ]]);
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);

        $block = $this->urlBlock($this->sitemap(), $uk->absoluteUrl());

        $this->assertStringContainsString('<xhtml:link rel="alternate" hreflang="ru-UA" href="'.$ru->absoluteUrl().'" />', $block);
    }

    public function test_a_draft_is_absent_and_its_pair_has_no_alternates(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $draft = $this->makeCase('cases_ru', 'ru', published: false);
        $this->link($uk, $draft);

        $xml = $this->sitemap();

        $this->assertStringNotContainsString($draft->absoluteUrl(), $xml);
        $this->assertStringNotContainsString('xhtml:link', $this->urlBlock($xml, $uk->absoluteUrl()));
    }

    public function test_a_redirect_puts_no_alternates_on_the_row_of_its_target(): void
    {
        $moved = $this->makeCase('cases', 'moved');
        $moved->set('redirect', '/contacts')->saveQuietly();
        $twin = $this->makeCase('cases_ru', 'moved');
        $this->link($moved, $twin);

        $block = $this->urlBlock($this->sitemap(), 'http://localhost/contacts');

        $this->assertStringNotContainsString($twin->absoluteUrl(), $block);
        $this->assertStringContainsString('hreflang="ru" href="http://localhost/ru/contacts"', $block);
    }

    public function test_a_pair_with_an_excluded_url_has_no_alternates(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);
        config(['pecotamic.sitemap.exclude_urls' => ['#^'.preg_quote((string) $ru->url(), '#').'$#']]);

        $xml = $this->sitemap();

        $this->assertStringNotContainsString($ru->absoluteUrl(), $xml);
        $this->assertStringNotContainsString('xhtml:link', $this->urlBlock($xml, $uk->absoluteUrl()));
    }

    public function test_a_member_that_the_filter_drops_leaves_the_alternates_of_its_group(): void
    {
        $this->addBelarusian();
        [$uk, $ru, $be] = $this->makeGroup();
        config(['pecotamic.sitemap.filter' => fn ($entry): bool => $entry->id() !== $be->id()]);

        $block = $this->urlBlock($this->sitemap(), $uk->absoluteUrl());

        $this->assertStringContainsString('href="'.$ru->absoluteUrl().'"', $block);
        $this->assertStringContainsString('hreflang="x-default"', $block);
        $this->assertStringNotContainsString($be->absoluteUrl(), $block);
    }

    public function test_an_excluded_default_member_takes_the_alternates_of_the_group_away(): void
    {
        $this->addBelarusian();
        [$uk, $ru] = $this->makeGroup();
        config(['pecotamic.sitemap.exclude_urls' => ['#^'.preg_quote((string) $uk->url(), '#').'$#']]);

        $this->assertStringNotContainsString('xhtml:link', $this->urlBlock($this->sitemap(), $ru->absoluteUrl()));
    }

    public function test_alternates_come_only_from_the_collections_that_the_sitemap_lists(): void
    {
        config(['pecotamic.sitemap.entry_types' => ['pages', 'pages_ru']]);
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);

        $keys = $this->app->make(SitemapEntries::class)->alternates()->keys()->all();

        $this->assertNotContains($uk->absoluteUrl(), $keys);
        $this->assertNotContains($ru->absoluteUrl(), $keys);
        $this->assertContains('http://localhost/contacts', $keys);
    }

    public function test_priority_and_changefreq_come_from_the_settings(): void
    {
        $this->makeCase('cases_ru', 'ru');
        $xml = $this->sitemap();

        $this->assertStringContainsString('<priority>0.8</priority>', $this->urlBlock($xml, 'http://localhost/ru/contacts'));
        $this->assertStringContainsString('<priority>0.5</priority>', $this->urlBlock($xml, 'http://localhost/ru/cases/test-ru'));
        $this->assertStringContainsString('<changefreq>monthly</changefreq>', $this->urlBlock($xml, 'http://localhost/ru/cases/test-ru'));
    }

    public function test_the_default_priority_and_changefreq_come_from_the_settings(): void
    {
        $this->changeSettings(['sitemap_priority' => 0.3, 'sitemap_changefreq' => 'weekly']);
        $this->makeCase('cases_ru', 'ru');
        $block = $this->urlBlock($this->sitemap(), 'http://localhost/ru/cases/test-ru');

        $this->assertStringContainsString('<priority>0.3</priority>', $block);
        $this->assertStringContainsString('<changefreq>weekly</changefreq>', $block);
    }

    public function test_it_starts_with_the_xml_declaration(): void
    {
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $this->sitemap());
    }

    private function sitemap(): string
    {
        return $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
    }

    /**
     * @return list<string>
     */
    private function locs(): array
    {
        preg_match_all('#<loc>([^<]+)</loc>#', $this->sitemap(), $matches);

        return collect($matches[1])->sort()->values()->all();
    }

    private function urlBlock(string $xml, string $loc): string
    {
        $pattern = '#<url>\s*<loc>'.preg_quote($loc, '#').'</loc>.*?</url>#s';
        $this->assertMatchesRegularExpression($pattern, $xml);
        preg_match($pattern, $xml, $match);

        return $match[0];
    }
}
