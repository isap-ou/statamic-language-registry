<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;

/**
 * The ready language switcher: docs/specs/language-registry.md, FR-15.
 */
class SwitcherTagTest extends TestCase
{
    use BuildsLanguageContent;

    public function test_the_pair_loops_over_all_languages_with_the_translation(): void
    {
        $this->buildSite();

        $this->assertSame('uk|Українська|UA|current|default|/contacts;ru|Русский|RU|||/ru/contacts;', $this->parse('switcher_loop', ['id' => 'contacts']));
    }

    public function test_the_pair_links_every_member_of_a_group(): void
    {
        $this->buildSite();
        $this->addBelarusian();
        [, $ru] = $this->makeGroup();
        app(Languages::class)->setCurrent('ru');

        $this->assertSame(
            'uk|Українська|UA||default|/cases/test-uk;ru|Русский|RU|current||/ru/cases/test-ru;be|Беларуская|BE|||/be/cases/test-be;',
            $this->parse('switcher_loop', ['id' => $ru->id()]),
        );
    }

    public function test_the_id_parameter_wins_and_the_current_language_comes_from_the_request(): void
    {
        $this->buildSite();
        app(Languages::class)->setCurrent('ru');

        $this->assertSame(
            'uk|UA||/contacts;ru|RU|current|/ru/contacts;',
            $this->parse('switcher_param', ['id' => 'home']),
        );
    }

    public function test_without_a_translation_it_goes_to_the_live_home_or_nowhere(): void
    {
        $this->buildSite();
        $case = $this->makeCase('cases', 'one');

        $this->assertSame('uk|Українська|UA|current|default|/cases/test-one;ru|Русский|RU|||/ru;', $this->parse('switcher_loop', ['id' => $case->id()]));
    }

    public function test_without_a_live_home_the_other_language_has_no_url(): void
    {
        $this->buildSite(ruHomePublished: false);
        $case = $this->makeCase('cases', 'one');

        $this->assertSame('uk|Українська|UA|current|default|/cases/test-one;ru|Русский|RU|||;', $this->parse('switcher_loop', ['id' => $case->id()]));
    }

    public function test_the_single_tag_renders_the_view(): void
    {
        $this->buildSite();

        $html = $this->parse('switcher_single', ['id' => 'contacts']);

        $this->assertStringContainsString('<span aria-current="true" title="Українська">UA</span>', $html);
        $this->assertMatchesRegularExpression('#<a href="/ru/contacts" hreflang="ru" lang="ru"\s+title="Русский">RU</a>#u', $html);
    }

    public function test_one_language_renders_nothing(): void
    {
        $this->changeSettings(['languages' => [static::settings()['languages'][0]], 'collection_pairs' => [], 'navigation_pairs' => [], 'global_pairs' => []]);

        $this->assertSame('', trim($this->parse('switcher_single', [])));
    }

    /**
     * Renders a fixture view. A view file is a template: Antlers::parse() treats its
     * string as content and blocks tags there.
     *
     * @param  array<string, mixed>  $context
     */
    private function parse(string $view, array $context): string
    {
        return view($view, $context)->render();
    }
}
