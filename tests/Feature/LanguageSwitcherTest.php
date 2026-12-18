<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;

/**
 * The language switcher goes to the published translation, else to the other home,
 * and hides while the other home is not live: docs/specs/language-registry.md, FR-4.
 */
class LanguageSwitcherTest extends TestCase
{
    use BuildsLanguageContent;

    public function test_it_goes_to_the_translation(): void
    {
        $this->buildSite();
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $this->link($uk, $ru);

        $this->get($uk->url())->assertSee('href="'.$ru->url().'" hreflang="ru"', false);
        $this->get($ru->url())->assertSee('href="'.$uk->url().'" hreflang="uk"', false);
    }

    public function test_without_a_published_translation_it_goes_to_the_other_home(): void
    {
        $this->buildSite();
        $uk = $this->makeCase('cases', 'uk');
        $draft = $this->makeCase('cases_ru', 'ru', published: false);
        $this->link($uk, $draft);

        $this->get($uk->url())
            ->assertSee('href="/ru" hreflang="ru"', false)
            ->assertDontSee($draft->url(), false);
    }

    public function test_it_is_hidden_while_the_other_home_is_not_published(): void
    {
        $this->buildSite(ruHomePublished: false);
        $uk = $this->makeCase('cases', 'uk');

        $this->get($uk->url())->assertOk()->assertDontSee('hreflang="ru"', false);
    }

    public function test_it_is_hidden_while_the_other_home_does_not_exist(): void
    {
        $this->buildSite();
        $this->changeSettings(['languages' => [
            static::settings()['languages'][0],
            [...static::settings()['languages'][1], 'prefix' => 'ru/no-such-home'],
        ]]);

        $uk = $this->makeCase('cases', 'uk');

        $this->get($uk->url())->assertOk()->assertDontSee('hreflang="ru"', false);
    }
}
