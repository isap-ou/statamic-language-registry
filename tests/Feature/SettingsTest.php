<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Isapp\LanguageRegistry\Data\LanguageData;
use Isapp\LanguageRegistry\Data\SettingsData;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Registry;
use Isapp\LanguageRegistry\Rules\LanguageRows;
use Isapp\LanguageRegistry\SettingsBlueprint;
use Isapp\LanguageRegistry\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\User;

/**
 * The settings page of the addon is the registry: docs/specs/language-registry.md, FR-10.
 */
class SettingsTest extends TestCase
{
    public function test_settings_rows_become_the_registry(): void
    {
        $registry = $this->registry();
        $handles = new Handles($registry, new Languages($registry));

        $this->assertSame('uk', $registry->defaultLanguage());
        $this->assertSame(['uk' => '/', 'ru' => '/ru'], $this->homeUris($registry));
        $this->assertSame(['uk' => 'pages', 'ru' => 'pages_ru'], $handles->collectionPairs()->get('pages')->all());
        $this->assertSame(['uk' => 'cases', 'ru' => 'cases_ru'], $handles->collectionPairs()->get('cases')->all());
        $this->assertSame(['main' => ['uk' => 'main', 'ru' => 'main_ru']], $handles->navigationPairs()->toArray());
        $this->assertSame(['reviews'], $registry->taggedCollections->all());
        $this->assertTrue($registry->injectHead);
        $this->assertFalse($registry->mirrorStructure);
        $this->assertTrue($registry->assetAlt);
    }

    public function test_a_pair_needs_a_known_other_language(): void
    {
        $registry = $this->app->make(Registry::class)->fromSettings([
            ...static::settings(),
            'collection_pairs' => [
                ['base' => ['pages'], 'language' => 'ru'],
                ['base' => 'news', 'language' => 'uk'],
                ['base' => 'blog', 'language' => 'de'],
            ],
        ]);

        $this->assertSame(['pages' => ['uk' => 'pages', 'ru' => 'pages_ru']], (new Handles($registry, new Languages($registry)))->collectionPairs()->toArray());
    }

    public function test_a_pair_with_a_twin_that_is_not_a_handle_is_dropped(): void
    {
        Log::spy();

        $registry = $this->app->make(Registry::class)->fromSettings([
            ...static::settings(),
            'collection_pairs' => [
                ['base' => 'pages', 'language' => 'ru', 'twin' => '../../config/app'],
                ['base' => 'cases', 'language' => 'ru', 'twin' => 'cases_copy'],
            ],
        ]);

        $this->assertSame(['cases' => ['uk' => 'cases', 'ru' => 'cases_copy']], (new Handles($registry, new Languages($registry)))->collectionPairs()->toArray());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_default_twin_of_a_key_with_a_hyphen_is_a_handle(): void
    {
        $registry = $this->app->make(Registry::class)->fromSettings([
            'languages' => [['key' => 'uk'], ['key' => 'pt-br', 'prefix' => 'pt-br']],
            'collection_pairs' => [['base' => 'pages', 'language' => 'pt-br']],
        ]);

        $this->assertSame(['pages' => ['uk' => 'pages', 'pt-br' => 'pages_pt_br']], (new Handles($registry, new Languages($registry)))->collectionPairs()->toArray());
    }

    public function test_a_locale_that_is_not_alpha_dash_becomes_the_key(): void
    {
        $registry = $this->app->make(Registry::class)->fromSettings(['languages' => [['key' => 'uk', 'locale' => '../uk'], ['key' => 'ru', 'prefix' => 'ru', 'locale' => 'ru_RU']]]);

        $this->assertSame(['uk' => 'uk', 'ru' => 'ru_RU'], $registry->languages->map(fn (LanguageData $language): string => $language->locale)->all());
    }

    public function test_without_settings_the_registry_has_one_language(): void
    {
        $registry = $this->app->make(Registry::class)->fromSettings([]);

        $this->assertSame('en', $registry->defaultLanguage());
        $this->assertSame(['en' => '/'], $this->homeUris($registry));
        $this->assertTrue($registry->collectionPairs->isEmpty());
    }

    public function test_the_first_language_has_no_prefix(): void
    {
        $registry = $this->app->make(Registry::class)->fromSettings(['languages' => [['key' => 'uk', 'prefix' => 'ua'], ['key' => 'ru', 'prefix' => '/ru/']]]);

        $this->assertSame(['uk' => '/', 'ru' => '/ru'], $this->homeUris($registry));
    }

    /**
     * @return array<string, array{list<array<string, string>>, bool}>
     */
    public static function languageRows(): array
    {
        return [
            'valid' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'ru', 'prefix' => 'ru']], true],
            'a prefix on the first row' => [[['key' => 'uk', 'prefix' => 'uk'], ['key' => 'ru', 'prefix' => 'ru']], false],
            'no prefix on another row' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'ru', 'prefix' => '']], false],
            'a key used twice' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'uk', 'prefix' => 'ua']], false],
            'a prefix used twice' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'ru', 'prefix' => 'ru'], ['key' => 'be', 'prefix' => 'ru']], false],
            'a bad key' => [[['key' => 'Uk!', 'prefix' => '']], false],
            'a key with a hyphen' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'pt-br', 'prefix' => 'pt-br']], true],
            'a key with a double underscore' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'a__b', 'prefix' => 'ab']], false],
            'a key with a trailing underscore' => [[['key' => 'uk', 'prefix' => ''], ['key' => 'pt_', 'prefix' => 'pt']], false],
        ];
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    #[DataProvider('languageRows')]
    public function test_the_language_rows_are_checked(array $rows, bool $passes): void
    {
        $this->assertSame($passes, Validator::make(['languages' => $rows], ['languages' => [new LanguageRows]])->passes());
    }

    public function test_the_settings_page_groups_its_fields_into_titled_sections(): void
    {
        $tabs = collect($this->app->make(SettingsBlueprint::class)->contents()['tabs']);
        $sections = $tabs->flatMap(fn (array $tab): array => $tab['sections']);

        $this->assertSame(['languages', 'pairs', 'collections', 'site'], $tabs->keys()->all());
        $this->assertGreaterThan(4, $sections->count());
        $this->assertTrue($sections->every(fn (array $section): bool => ($section['display'] ?? '') !== '' && ($section['instructions'] ?? '') !== ''));
        $this->assertSame([
            'languages',
            'collection_pairs', 'navigation_pairs', 'global_pairs',
            'mirror_structure', 'tagged_collections', 'shared_collections',
            'inject_head', 'inject_form_language', 'asset_alt', 'share_globals',
            'sitemap_changefreq', 'sitemap_priority', 'sitemap_priorities',
            'statamic_web', 'web',
        ], $sections->flatMap(fn (array $section): array => array_column($section['fields'], 'handle'))->all());
    }

    public function test_every_grid_takes_the_full_width_and_the_languages_offer_statamic_codes(): void
    {
        $fields = collect($this->app->make(SettingsBlueprint::class)->contents()['tabs'])
            ->flatMap(fn (array $tab): array => $tab['sections'])
            ->flatMap(fn (array $section): array => $section['fields'])
            ->mapWithKeys(fn (array $field): array => [$field['handle'] => $field['field']]);
        $grids = $fields->filter(fn (array $field): bool => $field['type'] === 'grid');
        $languageFields = collect($fields['languages']['fields'])->mapWithKeys(fn (array $field): array => [$field['handle'] => $field['field']]);

        $this->assertSame(['languages', 'collection_pairs', 'navigation_pairs', 'global_pairs', 'share_globals', 'sitemap_priorities'], $grids->keys()->all());
        $this->assertTrue($grids->every(fn (array $grid): bool => ($grid['full_width_setting'] ?? false) === true));
        $this->assertSame('table', $fields['languages']['mode']);
        $this->assertNotContains('required', $fields['languages']['validate']);
        $this->assertSame('select', $languageFields['key']['type']);
        $this->assertTrue($languageFields['key']['taggable']);
        $this->assertArrayHasKey('uk', $languageFields['key']['options']);
        $this->assertArrayHasKey('pt-BR', $languageFields['hreflang']['options']);
    }

    public function test_a_language_name_falls_back_to_english_when_statamic_has_no_translation(): void
    {
        // Statamic ships no uk dictionary file; a site with uk as the fallback got the raw key.
        $this->app->setLocale('uk');
        $this->app['translator']->setFallback('uk');

        $fields = collect($this->app->make(SettingsBlueprint::class)->contents()['tabs']['languages']['sections'][0]['fields'][0]['field']['fields'])
            ->mapWithKeys(fn (array $field): array => [$field['handle'] => $field['field']]);

        $this->assertSame('Ukrainian (uk)', $fields['key']['options']['uk']);
        $this->assertSame('Portuguese (Brazil) (pt-BR)', $fields['hreflang']['options']['pt-BR']);
        $this->assertSame([], collect($fields['key']['options'])->filter(fn (string $label): bool => str_contains($label, '::'))->all());
    }

    public function test_the_og_locales_come_from_intl_when_the_system_lists_none(): void
    {
        if (! class_exists(\ResourceBundle::class)) {
            $this->markTestSkipped('The intl extension is not loaded.');
        }

        // A Docker image without system locales: `locale -a` gives only C and POSIX.
        Cache::forever('statamic.dictionaries.locales', []);

        $fields = collect($this->app->make(SettingsBlueprint::class)->contents()['tabs']['languages']['sections'][0]['fields'][0]['field']['fields'])
            ->mapWithKeys(fn (array $field): array => [$field['handle'] => $field['field']]);

        $this->assertSame('uk_UA', $fields['og']['options']['uk_UA'] ?? null);
        $this->assertArrayNotHasKey('uk', $fields['og']['options']);
    }

    public function test_the_settings_page_needs_at_least_one_language(): void
    {
        $this->actingAs(User::make()->email('admin@example.com')->makeSuper()->save());

        $this->patchJson(cp_route('addons.settings.update', 'language-registry'), [...$this->submitted(), 'languages' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['languages']);
    }

    public function test_a_super_user_opens_and_saves_the_settings_page(): void
    {
        $this->actingAs(User::make()->email('admin@example.com')->makeSuper()->save());

        $this->get(cp_route('addons.settings.edit', 'language-registry'))->assertOk();

        $this->patchJson(cp_route('addons.settings.update', 'language-registry'), [
            ...$this->submitted(),
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
        ])->assertOk();

        $stored = app(SettingsRepository::class)->stored[$this->addonId()];
        $this->assertSame('be', $stored['languages'][2]['key']);
        $this->assertSame('pages', $stored['collection_pairs'][0]['base']);
    }

    public function test_the_settings_page_rejects_a_prefix_on_the_first_language(): void
    {
        $this->actingAs(User::make()->email('admin@example.com')->makeSuper()->save());

        $this->patchJson(cp_route('addons.settings.update', 'language-registry'), [
            ...$this->submitted(),
            'languages' => [['key' => 'uk', 'prefix' => 'uk']],
        ])->assertUnprocessable();
    }

    public function test_the_settings_page_rejects_a_twin_that_is_not_a_handle_and_a_reserved_variable(): void
    {
        $this->actingAs(User::make()->email('admin@example.com')->makeSuper()->save());

        $this->patchJson(cp_route('addons.settings.update', 'language-registry'), [
            ...$this->submitted(),
            'global_pairs' => [['base' => 'site_settings', 'language' => 'ru', 'twin' => '../x']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['global_pairs.0.twin']);

        $this->patchJson(cp_route('addons.settings.update', 'language-registry'), [
            ...$this->submitted(),
            'share_globals' => [['variable' => '__env', 'global' => 'site_settings']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['share_globals.0.variable']);
    }

    /**
     * The settings as the CP form sends them: a relationship field sends a list.
     *
     * @return array<string, mixed>
     */
    private function submitted(): array
    {
        $settings = static::settings();

        foreach (['collection_pairs', 'navigation_pairs'] as $grid) {
            $settings[$grid] = collect($settings[$grid])->map(fn (array $row): array => [...$row, 'base' => [$row['base']]])->all();
        }

        return $settings;
    }

    /**
     * @return array<string, string>
     */
    private function homeUris(SettingsData $registry): array
    {
        return $registry->languages->map(fn (LanguageData $language): string => $language->homeUri())->all();
    }
}
