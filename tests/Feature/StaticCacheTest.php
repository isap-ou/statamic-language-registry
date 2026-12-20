<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Mockery;
use Statamic\Addons\Addon as AddonClass;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Events\AddonSettingsSaved;
use Statamic\Events\EntryScheduleReached;
use Statamic\Events\StaticCacheCleared;
use Statamic\Facades\Addon;
use Statamic\Facades\Entry;
use Statamic\StaticCaching\Invalidator;

/**
 * The static cache follows the language switcher and the partner pages:
 * docs/specs/language-registry.md, FR-3.
 */
class StaticCacheTest extends TestCase
{
    use BuildsLanguageContent;

    public function test_a_status_change_of_a_language_home_flushes_the_static_cache(): void
    {
        $this->buildSite(ruHomePublished: false);
        Event::fake([StaticCacheCleared::class]);

        Entry::find('ru')->published(true)->save();
        Entry::find('ru')->published(false)->save();

        Event::assertDispatchedTimes(StaticCacheCleared::class, 2);
    }

    public function test_a_home_saved_without_a_status_change_keeps_the_static_cache(): void
    {
        $this->buildSite();
        Event::fake([StaticCacheCleared::class]);

        Entry::find('ru')->set('title', 'Главная страница')->save();

        Event::assertNotDispatched(StaticCacheCleared::class);
    }

    public function test_a_status_change_of_another_page_keeps_the_static_cache(): void
    {
        $this->buildSite();
        Event::fake([StaticCacheCleared::class]);

        Entry::find('contacts')->published(false)->save();

        Event::assertNotDispatched(StaticCacheCleared::class);
    }

    public function test_a_deleted_language_home_flushes_the_static_cache(): void
    {
        $this->buildSite();
        Event::fake([StaticCacheCleared::class]);

        Entry::find('ru')->delete();

        Event::assertDispatchedTimes(StaticCacheCleared::class, 1);
    }

    public function test_a_language_home_that_goes_live_by_its_date_flushes_the_static_cache(): void
    {
        $this->buildSite(ruHomePublished: false);
        Event::fake([StaticCacheCleared::class]);
        $home = Entry::find('ru')->published(true);
        $home->saveQuietly();

        EntryScheduleReached::dispatch($this->fresh($home));

        Event::assertDispatchedTimes(StaticCacheCleared::class, 1);
    }

    public function test_a_reached_schedule_invalidates_the_partner(): void
    {
        $this->buildSite();
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');
        $this->link($uk, $ru);

        $invalidator = Mockery::spy(Invalidator::class);
        $this->app->instance(Invalidator::class, $invalidator);

        EntryScheduleReached::dispatch($this->fresh($ru));

        $invalidator->shouldHaveReceived('invalidate')
            ->with(Mockery::on(fn ($entry): bool => $entry instanceof EntryContract && $entry->id() === $uk->id()));
    }

    public function test_a_save_of_the_settings_flushes_the_static_cache(): void
    {
        Event::fake([StaticCacheCleared::class]);

        Addon::get($this->addonId())->settings()->set(static::settings())->save();

        Event::assertDispatchedTimes(StaticCacheCleared::class, 1);
    }

    public function test_a_save_of_another_addon_keeps_the_static_cache(): void
    {
        Event::fake([StaticCacheCleared::class]);
        $settings = $this->app->make(SettingsRepository::class)->make(AddonClass::make('vendor/other-addon'), []);

        AddonSettingsSaved::dispatch($settings);

        Event::assertNotDispatched(StaticCacheCleared::class);
    }
}
