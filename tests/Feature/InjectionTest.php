<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Collection;

/**
 * The language markup comes without template edits: docs/specs/language-registry.md, FR-14.
 */
class InjectionTest extends TestCase
{
    use BuildsLanguageContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
        Collection::findByHandle('cases')->template('bare')->save();
        Collection::findByHandle('cases_ru')->template('bare')->save();
        $this->link($this->makeCase('cases', 'one'), $this->makeCase('cases_ru', 'one'));
    }

    public function test_a_bare_page_gets_lang_alternates_and_og_locale(): void
    {
        $html = $this->get('/ru/cases/test-one')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="ru" class="page">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="ru" href="http://localhost/ru/cases/test-one">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="uk" href="http://localhost/cases/test-one">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="http://localhost/cases/test-one">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="ru_RU">', $html);
    }

    public function test_only_statamic_forms_without_a_language_input_get_one(): void
    {
        $html = $this->get('/ru/cases/test-one')->getContent();

        $this->assertStringContainsString('action="/!/forms/contact"><input type="hidden" name="language" value="ru"><input name="email">', $html);
        $this->assertSame(2, substr_count($html, 'name="language"'));
        $this->assertStringContainsString('<form action="/search"><input name="q">', $html);
    }

    public function test_a_page_with_its_own_markup_keeps_it(): void
    {
        $html = $this->get('/contacts')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<html'));
        $this->assertStringContainsString('<html lang="uk">', $html);
        $this->assertSame(1, substr_count($html, 'og:locale'));
        $this->assertSame(3, substr_count($html, '<link rel="alternate"'));
    }

    public function test_the_head_toggle_turns_off_only_the_head(): void
    {
        $this->changeSettings(['inject_head' => false]);

        $html = $this->get('/ru/cases/test-one')->getContent();

        $this->assertStringContainsString('<html class="page">', $html);
        $this->assertStringNotContainsString('hreflang', $html);
        $this->assertSame(2, substr_count($html, 'name="language"'));
    }

    public function test_the_form_toggle_turns_off_only_the_form_input(): void
    {
        $this->changeSettings(['inject_form_language' => false]);

        $html = $this->get('/ru/cases/test-one')->getContent();

        $this->assertStringContainsString('<html lang="ru" class="page">', $html);
        $this->assertStringContainsString('hreflang="ru"', $html);
        $this->assertSame(1, substr_count($html, 'name="language"'));
    }

    public function test_the_markup_takes_hreflang_and_og_from_the_settings_not_the_key(): void
    {
        $this->changeSettings(['languages' => [
            static::settings()['languages'][0],
            ['key' => 'ru', 'prefix' => 'ru', 'locale' => 'ru_UA', 'hreflang' => 'ru-UA', 'og' => 'ru_UA'],
        ]]);

        $html = $this->get('/ru/cases/test-one')->getContent();

        $this->assertStringContainsString('<html lang="ru-UA" class="page">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="ru-UA" href="http://localhost/ru/cases/test-one">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="ru_UA">', $html);
        $this->assertStringContainsString('<input type="hidden" name="language" value="ru">', $html);
    }
}
