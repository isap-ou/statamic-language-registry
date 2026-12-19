<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\GlobalsLocalizer;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\GlobalSet;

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

    public function test_value_gives_the_augmented_value_with_the_fallback(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('contacts_link', 'entry::contacts')->save();

        $this->assertSame('/contacts', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('contacts_link')->url());
    }

    public function test_value_takes_the_set_that_fills_the_field(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('contacts_link', 'entry::contacts')->save();
        GlobalSet::findByHandle('site_settings_ru')->inDefaultSite()->set('contacts_link', 'entry::ru-contacts')->save();

        $this->assertSame('/ru/contacts', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('contacts_link')->url());
    }

    public function test_value_of_an_empty_field_gives_the_default(): void
    {
        $this->assertSame('none', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('contacts_link', 'none'));
    }

    public function test_without_fallback_reads_only_the_own_set(): void
    {
        $globals = $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->withoutFallback();

        $this->assertSame('г. Харьков', $globals->get('address'));
        $this->assertNull($globals->get('phone'));
    }

    public function test_without_fallback_keeps_the_default_language_set(): void
    {
        $this->assertSame('+380000000000', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'uk')->withoutFallback()->get('phone'));
    }

    public function test_value_falls_back_when_the_own_link_leads_nowhere(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('contacts_link', 'entry::contacts')->save();
        GlobalSet::findByHandle('site_settings_ru')->inDefaultSite()->set('contacts_link', 'entry::deleted')->save();

        $this->assertSame('/contacts', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('contacts_link')->url());
    }

    public function test_value_without_fallback_reads_only_the_own_set(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('contacts_link', 'entry::contacts')->save();

        $this->assertSame('none', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->withoutFallback()->value('contacts_link', 'none'));
    }

    public function test_value_of_a_field_no_set_stores_gives_the_field_default(): void
    {
        $this->assertSame('Mon-Fri 9-18', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('hours', 'none'));
        $this->assertSame('Mon-Fri 9-18', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'uk')->value('hours', 'none'));
    }

    public function test_value_without_fallback_gives_the_field_default(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('hours', 'Mon-Sat 10-16')->save();

        $this->assertSame('Mon-Fri 9-18', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->withoutFallback()->value('hours'));
    }

    public function test_a_stored_value_wins_over_the_field_default(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('hours', 'Mon-Sat 10-16')->save();

        $this->assertSame('Mon-Sat 10-16', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('hours'));
    }

    public function test_a_stored_value_that_augments_to_nothing_gives_no_field_default(): void
    {
        GlobalSet::findByHandle('site_settings')->inDefaultSite()->set('contacts_link', 'entry::deleted')->save();

        $this->assertSame('none', $this->app->make(GlobalsLocalizer::class)->for('site_settings', 'ru')->value('contacts_link', 'none'));
    }
}
