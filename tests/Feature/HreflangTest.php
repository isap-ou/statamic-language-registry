<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Isapp\LanguageRegistry\Translations;
use Statamic\Facades\Entry;

/**
 * hreflang only for a published pair; html lang and og:locale per language:
 * docs/specs/language-registry.md, FR-4.
 */
class HreflangTest extends TestCase
{
    use BuildsLanguageContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
    }

    public function test_a_published_pair_gets_reciprocal_alternates_and_x_default(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);

        $expected = [
            '<link rel="alternate" hreflang="uk" href="'.$uk->absoluteUrl().'">',
            '<link rel="alternate" hreflang="ru" href="'.$ru->absoluteUrl().'">',
            '<link rel="alternate" hreflang="x-default" href="'.$uk->absoluteUrl().'">',
        ];

        $this->get($uk->url())->assertOk()->assertSeeInOrder($expected, false);
        $this->get($ru->url())->assertOk()->assertSeeInOrder($expected, false);
    }

    public function test_every_live_member_of_a_group_of_three_gets_all_alternates(): void
    {
        $this->addBelarusian();
        [$uk, $ru, $be] = $this->makeGroup();

        $expected = [
            '<link rel="alternate" hreflang="uk" href="'.$uk->absoluteUrl().'">',
            '<link rel="alternate" hreflang="ru" href="'.$ru->absoluteUrl().'">',
            '<link rel="alternate" hreflang="be" href="'.$be->absoluteUrl().'">',
            '<link rel="alternate" hreflang="x-default" href="'.$uk->absoluteUrl().'">',
        ];

        foreach ([$uk, $ru, $be] as $entry) {
            $this->get($entry->url())->assertOk()->assertSeeInOrder($expected, false);
        }
    }

    public function test_a_draft_member_of_a_group_is_left_out_of_the_alternates(): void
    {
        $this->addBelarusian();
        [$uk, $ru] = $this->makeGroup(bePublished: false);

        $this->get($ru->url())->assertOk()
            ->assertSeeInOrder([
                '<link rel="alternate" hreflang="uk" href="'.$uk->absoluteUrl().'">',
                '<link rel="alternate" hreflang="ru" href="'.$ru->absoluteUrl().'">',
                '<link rel="alternate" hreflang="x-default" href="'.$uk->absoluteUrl().'">',
            ], false)
            ->assertDontSee('hreflang="be"', false);
    }

    public function test_a_page_with_a_draft_pair_gets_no_alternates(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru', published: false);
        $this->link($uk, $ru);

        $this->get($uk->url())->assertOk()->assertDontSee('<link rel="alternate" hreflang=', false);
    }

    public function test_a_redirect_is_not_a_live_translation(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $ru->set('redirect', '/contacts')->saveQuietly();
        $this->link($uk, $ru);

        $this->get($uk->url())->assertOk()->assertDontSee('<link rel="alternate" hreflang=', false);
        $this->assertNull($this->app->make(Translations::class)->translationIn($this->fresh($uk), 'ru'));
    }

    public function test_a_draft_page_gets_no_alternates(): void
    {
        $uk = $this->makeCase('cases', 'uk', published: false);
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);

        $this->assertTrue($this->app->make(Translations::class)->alternates($this->fresh($uk))->isEmpty());
    }

    public function test_a_page_without_a_pair_gets_no_alternates(): void
    {
        $uk = $this->makeCase('cases', 'uk');

        $this->get($uk->url())->assertOk()->assertDontSee('<link rel="alternate" hreflang=', false);
    }

    public function test_the_ru_home_in_the_uk_pages_collection_pairs_with_the_uk_home(): void
    {
        $this->get('/ru')
            ->assertOk()
            ->assertSee('<link rel="alternate" hreflang="uk" href="http://localhost">', false)
            ->assertSee('<link rel="alternate" hreflang="ru" href="http://localhost/ru">', false);
    }

    public function test_a_link_to_a_missing_entry_gives_no_translation(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $uk->set('translation', 'deleted-long-ago')->saveQuietly();

        $this->assertNull(app(Translations::class)->translationOf(Entry::find($uk->id())));
    }

    public function test_html_lang_and_og_locale_follow_the_language(): void
    {
        $this->get('/')
            ->assertSee('<html lang="uk">', false)
            ->assertSee('<meta property="og:locale" content="uk_UA">', false);

        $this->get('/ru')
            ->assertSee('<html lang="ru">', false)
            ->assertSee('<meta property="og:locale" content="ru_RU">', false);
    }
}
