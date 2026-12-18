<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\GlobalsLocalizer;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;

/**
 * Global values per language with a per-field fallback to the default language:
 * docs/specs/language-registry.md, FR-5.
 */
class LocalizedGlobalsTest extends TestCase
{
    use BuildsLanguageContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
    }

    public function test_a_ru_value_wins_in_ru(): void
    {
        $this->assertSame('г. Харьков', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->get('address'));
    }

    public function test_an_empty_ru_field_falls_back_to_uk(): void
    {
        $this->assertSame('+380000000000', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->get('phone'));
    }

    public function test_uk_never_reads_the_ru_set(): void
    {
        $this->assertSame('м. Харків', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'uk')->get('address'));
    }

    public function test_a_missing_field_gives_the_default(): void
    {
        $this->assertSame('none', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->get('no_such_field', 'none'));
    }

    public function test_a_missing_set_gives_the_default(): void
    {
        $this->assertSame('none', $this->app->make(GlobalsLocalizer::class)->for('no_such_set', 'ru')->get('address', 'none'));
    }
}
