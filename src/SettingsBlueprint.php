<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Facades\View;
use Isapp\LanguageRegistry\Data\LanguageData;
use Isapp\LanguageRegistry\Enums\ChangeFrequency;
use Isapp\LanguageRegistry\Rules\LanguageRows;
use ResourceBundle;
use Statamic\Facades\Dictionary;
use Statamic\Facades\GlobalSet;
use Statamic\Rules\Handle;

/**
 * The fields of the settings page of the addon in the Control Panel.
 *
 * It is built per request, so the selects list the global sets and the languages that
 * exist now. Building the page reads the saved settings, and reading the settings
 * builds the page again (Statamic fills the field defaults). The second build gets
 * no language options, so the loop ends. The ServiceProvider binds it as a singleton,
 * so the guard holds across both builds.
 *
 * @see docs/specs/language-registry.md (FR-10)
 */
class SettingsBlueprint
{
    private bool $building = false;

    public function __construct(private readonly Registry $registry) {}

    /**
     * @return array<string, mixed>
     */
    public function contents(): array
    {
        if ($this->building) {
            return $this->tabs([]);
        }

        $this->building = true;

        try {
            return $this->tabs($this->otherLanguages());
        } finally {
            $this->building = false;
        }
    }

    /**
     * @param  array<string, string>  $otherLanguages
     * @return array<string, mixed>
     */
    private function tabs(array $otherLanguages): array
    {
        $language = [
            'type' => 'select',
            'display' => __('language-registry::settings.language'),
            'options' => $otherLanguages,
            'validate' => ['required'],
        ];

        $twin = [
            'type' => 'text',
            'display' => __('language-registry::settings.twin'),
            'instructions' => __('language-registry::settings.twin_instructions'),
            'validate' => ['nullable', 'new '.Handle::class],
        ];

        $setting = fn (string $key): string => __('language-registry::settings.'.$key);

        return [
            'tabs' => [
                'languages' => $this->tab($setting('tab_languages'), [
                    $this->section($setting('languages'), $setting('languages_instructions'), [
                        'languages' => $this->languagesGrid($setting),
                    ]),
                ]),
                'pairs' => $this->tab($setting('tab_pairs'), [
                    $this->section($setting('collection_pairs'), $setting('collection_pairs_instructions'), [
                        'collection_pairs' => $this->pairGrid($setting('collection_pairs'), ['type' => 'collections', 'max_items' => 1, 'mode' => 'select'], $language, $twin),
                    ]),
                    $this->section($setting('navigation_pairs'), $setting('navigation_pairs_instructions'), [
                        'navigation_pairs' => $this->pairGrid($setting('navigation_pairs'), ['type' => 'navs', 'max_items' => 1, 'mode' => 'select'], $language, $twin),
                    ]),
                    $this->section($setting('global_pairs'), $setting('global_pairs_instructions'), [
                        'global_pairs' => $this->pairGrid($setting('global_pairs'), ['type' => 'select', 'options' => $this->globalSets()], $language, $twin),
                    ]),
                ]),
                'collections' => $this->tab($setting('tab_collections'), [
                    $this->section($setting('section_structure'), $setting('section_structure_instructions'), [
                        'mirror_structure' => ['type' => 'toggle', 'default' => false, 'display' => $setting('mirror_structure'), 'instructions' => $setting('mirror_structure_instructions')],
                    ]),
                    $this->section($setting('section_collections_by_language'), $setting('section_collections_by_language_instructions'), [
                        'tagged_collections' => ['type' => 'collections', 'mode' => 'select', 'display' => $setting('tagged_collections'), 'instructions' => $setting('tagged_collections_instructions')],
                        'shared_collections' => ['type' => 'collections', 'mode' => 'select', 'display' => $setting('shared_collections'), 'instructions' => $setting('shared_collections_instructions')],
                    ]),
                ]),
                'site' => $this->tab($setting('tab_site'), [
                    $this->section($setting('section_markup'), $setting('section_markup_instructions'), [
                        'inject_head' => ['type' => 'toggle', 'default' => true, 'display' => $setting('inject_head'), 'instructions' => $setting('inject_head_instructions')],
                        'inject_form_language' => ['type' => 'toggle', 'default' => true, 'display' => $setting('inject_form_language'), 'instructions' => $setting('inject_form_language_instructions')],
                    ]),
                    $this->section($setting('section_images'), $setting('section_images_instructions'), [
                        'asset_alt' => ['type' => 'toggle', 'default' => true, 'display' => $setting('asset_alt'), 'instructions' => $setting('asset_alt_instructions')],
                    ]),
                    $this->section($setting('share_globals'), $setting('share_globals_instructions'), [
                        'share_globals' => [
                            'type' => 'grid',
                            'full_width_setting' => true,
                            'mode' => 'table',
                            'display' => $setting('share_globals'),
                            'hide_display' => true,
                            'fields' => $this->fields([
                                'variable' => ['type' => 'text', 'display' => $setting('variable'), 'validate' => ['required', 'alpha_dash', 'not_in:'.$this->sharedViewNames()]],
                                'global' => ['type' => 'select', 'display' => $setting('global'), 'options' => $this->globalSets(), 'validate' => ['required']],
                            ]),
                        ],
                    ]),
                    $this->section($setting('section_sitemap'), $setting('section_sitemap_instructions'), [
                        'sitemap_changefreq' => ['type' => 'select', 'display' => $setting('sitemap_changefreq'), 'default' => 'monthly', 'options' => $this->changeFrequencies(), 'width' => 50],
                        'sitemap_priority' => ['type' => 'float', 'display' => $setting('sitemap_priority'), 'default' => 0.5, 'width' => 50],
                        'sitemap_priorities' => [
                            'type' => 'grid',
                            'full_width_setting' => true,
                            'mode' => 'table',
                            'display' => $setting('sitemap_priorities'),
                            'fields' => $this->fields([
                                'collection' => ['type' => 'collections', 'max_items' => 1, 'mode' => 'select', 'display' => $setting('collection'), 'validate' => ['required']],
                                'priority' => ['type' => 'float', 'display' => $setting('priority'), 'validate' => ['required', 'numeric', 'between:0,1']],
                            ]),
                        ],
                    ]),
                    $this->section($setting('section_middleware'), $setting('section_middleware_instructions'), [
                        'statamic_web' => ['type' => 'toggle', 'default' => true, 'display' => $setting('statamic_web'), 'instructions' => $setting('statamic_web_instructions'), 'width' => 50],
                        'web' => ['type' => 'toggle', 'default' => true, 'display' => $setting('web'), 'instructions' => $setting('web_instructions'), 'width' => 50],
                    ]),
                ]),
            ],
        ];
    }

    /**
     * The languages as a table, as on Statamic's own Sites page (Sites::blueprint()).
     *
     * @param  callable(string): string  $setting
     * @return array<string, mixed>
     */
    private function languagesGrid(callable $setting): array
    {
        return [
            'type' => 'grid',
            'display' => $setting('languages'),
            'hide_display' => true,
            'full_width_setting' => true,
            'mode' => 'table',
            'stack_at' => 925,
            'fullscreen' => false,
            'add_row' => $setting('add_language'),
            'min_rows' => 1,
            'validate' => ['new '.LanguageRows::class],
            'fields' => $this->fields([
                'key' => [...$this->codeSelect($this->languageCodes()), 'display' => $setting('key'), 'validate' => ['required'], 'width' => 16],
                'name' => ['type' => 'text', 'display' => $setting('name'), 'instructions' => $setting('empty_is_key'), 'width' => 16],
                'label' => ['type' => 'text', 'display' => $setting('label'), 'instructions' => $setting('empty_is_key_in_capitals'), 'width' => 12],
                'prefix' => ['type' => 'text', 'display' => $setting('prefix'), 'instructions' => $setting('prefix_instructions'), 'width' => 12],
                'locale' => [...$this->codeSelect($this->languageCodes()), 'display' => $setting('locale'), 'instructions' => $setting('empty_is_key'), 'validate' => ['nullable', 'alpha_dash'], 'width' => 14],
                'hreflang' => [...$this->codeSelect($this->hreflangCodes()), 'display' => 'hreflang', 'instructions' => $setting('empty_is_key'), 'width' => 14],
                'og' => [...$this->codeSelect($this->ogLocales()), 'display' => 'og:locale', 'width' => 16],
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $language
     * @param  array<string, mixed>  $twin
     * @return array<string, mixed>
     */
    private function pairGrid(string $display, array $base, array $language, array $twin): array
    {
        return [
            'type' => 'grid',
            'full_width_setting' => true,
            'mode' => 'table',
            'display' => $display,
            'hide_display' => true,
            'fields' => $this->fields([
                'base' => [...$base, 'display' => __('language-registry::settings.base'), 'validate' => ['required']],
                'language' => $language,
                'twin' => $twin,
            ]),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return array<string, mixed>
     */
    private function tab(string $display, array $sections): array
    {
        return ['display' => $display, 'sections' => $sections];
    }

    /**
     * A section with a title and an explanation, as on the settings page of a collection.
     *
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function section(string $display, string $instructions, array $fields): array
    {
        return ['display' => $display, 'instructions' => $instructions, 'fields' => $this->fields($fields)];
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<array{handle: string, field: array<string, mixed>}>
     */
    private function fields(array $fields): array
    {
        return collect($fields)
            ->map(fn (array $field, string $handle): array => ['handle' => $handle, 'field' => $field])
            ->values()
            ->all();
    }

    /**
     * The languages after the first row of the saved settings: key => name.
     *
     * @return array<string, string>
     */
    private function otherLanguages(): array
    {
        return $this->registry->settings()->languages
            ->slice(1)
            ->map(fn (LanguageData $language): string => $language->name)
            ->all();
    }

    /**
     * The view variables that Laravel shares with every view (`errors`, `__env`, `app`)
     * and the names already shared now. A share-globals row may not take one of them.
     */
    private function sharedViewNames(): string
    {
        return collect(['errors', '__env', 'app'])
            ->merge(collect(View::getShared())->keys())
            ->unique()
            ->implode(',');
    }

    /**
     * @return array<string, string>
     */
    private function changeFrequencies(): array
    {
        return collect(ChangeFrequency::cases())
            ->mapWithKeys(fn (ChangeFrequency $frequency): array => [$frequency->value => $frequency->value])
            ->all();
    }

    /**
     * A searchable select that also takes a value outside its options, as the locale
     * field of Statamic's Sites page. It stores one string.
     *
     * @param  array<string, string>  $options
     * @return array<string, mixed>
     */
    private function codeSelect(array $options): array
    {
        return ['type' => 'select', 'options' => $options, 'searchable' => true, 'taggable' => true, 'clearable' => true, 'max_items' => 1];
    }

    /**
     * The codes of Statamic's `languages` dictionary: code => "Name (code)".
     *
     * @return array<string, string>
     */
    private function languageCodes(): array
    {
        return collect(Dictionary::find('languages')->options())
            ->mapWithKeys(fn (string $name, string $code): array => [$code => $this->languageName($name, $code).' ('.$code.')'])
            ->all();
    }

    /**
     * The name of a language code. Statamic translates the names for a few CP languages
     * only (no `uk`); without a translation, `__()` gives the key back. Then the English
     * name is used, else the code.
     */
    private function languageName(string $name, string $code): string
    {
        $key = 'statamic::dictionary-languages.'.$code;

        if ($name !== $key) {
            return $name;
        }

        $english = __($key, [], 'en');

        return $english !== $key ? $english : $code;
    }

    /**
     * The same codes in hreflang form: `pt_BR` becomes `pt-BR`.
     *
     * @return array<string, string>
     */
    private function hreflangCodes(): array
    {
        return collect($this->languageCodes())
            ->mapWithKeys(fn (string $label, string $code): array => [str_replace('_', '-', $code) => str_replace('_', '-', $label)])
            ->all();
    }

    /**
     * The locales of the server, from Statamic's `locales` dictionary (`uk_UA`); when the
     * server lists none, the locales of ICU (the intl extension).
     *
     * @return array<string, string>
     */
    private function ogLocales(): array
    {
        $options = Dictionary::find('locales')->options();

        if ($options !== [] || ! class_exists(ResourceBundle::class)) {
            return $options;
        }

        // A Docker image often has no system locales, so Statamic lists none: ask ICU.
        return collect(ResourceBundle::getLocales(''))
            ->filter(fn (string $locale): bool => preg_match('/^[a-z]{2,3}_[A-Z]{2}$/', $locale) === 1)
            ->mapWithKeys(fn (string $locale): array => [$locale => $locale])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function globalSets(): array
    {
        return GlobalSet::all()->mapWithKeys(fn ($set): array => [$set->handle() => (string) $set->title()])->all();
    }
}
