<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Facades\View;
use Isapp\LanguageRegistry\Data\LanguageData;
use Isapp\LanguageRegistry\Enums\ChangeFrequency;
use Isapp\LanguageRegistry\Rules\LanguageRows;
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
                        'languages' => [
                            'type' => 'grid',
                            'display' => $setting('languages'),
                            'hide_display' => true,
                            'mode' => 'stacked',
                            'min_rows' => 1,
                            'validate' => ['required', 'new '.LanguageRows::class],
                            'fields' => $this->fields([
                                'key' => ['type' => 'text', 'display' => $setting('key'), 'validate' => ['required'], 'width' => 33],
                                'name' => ['type' => 'text', 'display' => $setting('name'), 'width' => 33],
                                'label' => ['type' => 'text', 'display' => $setting('label'), 'width' => 33],
                                'prefix' => ['type' => 'text', 'display' => $setting('prefix'), 'instructions' => $setting('prefix_instructions'), 'width' => 25],
                                'locale' => ['type' => 'text', 'display' => $setting('locale'), 'validate' => ['nullable', 'alpha_dash'], 'width' => 25],
                                'hreflang' => ['type' => 'text', 'display' => 'hreflang', 'width' => 25],
                                'og' => ['type' => 'text', 'display' => 'og:locale', 'width' => 25],
                            ]),
                        ],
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
                    $this->section($setting('share_globals'), $setting('share_globals_instructions'), [
                        'share_globals' => [
                            'type' => 'grid',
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
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $language
     * @param  array<string, mixed>  $twin
     * @return array<string, mixed>
     */
    private function pairGrid(string $display, array $base, array $language, array $twin): array
    {
        return [
            'type' => 'grid',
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
     * @return array<string, string>
     */
    private function globalSets(): array
    {
        return GlobalSet::all()->mapWithKeys(fn ($set): array => [$set->handle() => (string) $set->title()])->all();
    }
}
