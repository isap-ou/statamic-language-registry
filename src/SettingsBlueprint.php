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

        return [
            'tabs' => [
                'languages' => $this->tab(__('language-registry::settings.tab_languages'), [
                    'languages' => [
                        'type' => 'grid',
                        'display' => __('language-registry::settings.languages'),
                        'instructions' => __('language-registry::settings.languages_instructions'),
                        'mode' => 'stacked',
                        'min_rows' => 1,
                        'validate' => ['required', 'new '.LanguageRows::class],
                        'fields' => $this->fields([
                            'key' => ['type' => 'text', 'display' => __('language-registry::settings.key'), 'validate' => ['required'], 'width' => 33],
                            'name' => ['type' => 'text', 'display' => __('language-registry::settings.name'), 'width' => 33],
                            'label' => ['type' => 'text', 'display' => __('language-registry::settings.label'), 'width' => 33],
                            'prefix' => ['type' => 'text', 'display' => __('language-registry::settings.prefix'), 'instructions' => __('language-registry::settings.prefix_instructions'), 'width' => 25],
                            'locale' => ['type' => 'text', 'display' => __('language-registry::settings.locale'), 'validate' => ['nullable', 'alpha_dash'], 'width' => 25],
                            'hreflang' => ['type' => 'text', 'display' => 'hreflang', 'width' => 25],
                            'og' => ['type' => 'text', 'display' => 'og:locale', 'width' => 25],
                        ]),
                    ],
                ]),
                'pairs' => $this->tab(__('language-registry::settings.tab_pairs'), [
                    'collection_pairs' => $this->pairGrid(__('language-registry::settings.collection_pairs'), ['type' => 'collections', 'max_items' => 1, 'mode' => 'select'], $language, $twin),
                    'navigation_pairs' => $this->pairGrid(__('language-registry::settings.navigation_pairs'), ['type' => 'navs', 'max_items' => 1, 'mode' => 'select'], $language, $twin),
                    'global_pairs' => $this->pairGrid(__('language-registry::settings.global_pairs'), ['type' => 'select', 'options' => $this->globalSets()], $language, $twin),
                ]),
                'collections' => $this->tab(__('language-registry::settings.tab_collections'), [
                    'mirror_structure' => ['type' => 'toggle', 'default' => false, 'display' => __('language-registry::settings.mirror_structure'), 'instructions' => __('language-registry::settings.mirror_structure_instructions')],
                    'tagged_collections' => ['type' => 'collections', 'mode' => 'select', 'display' => __('language-registry::settings.tagged_collections'), 'instructions' => __('language-registry::settings.tagged_collections_instructions')],
                    'shared_collections' => ['type' => 'collections', 'mode' => 'select', 'display' => __('language-registry::settings.shared_collections'), 'instructions' => __('language-registry::settings.shared_collections_instructions')],
                ]),
                'site' => $this->tab(__('language-registry::settings.tab_site'), [
                    'inject_head' => ['type' => 'toggle', 'default' => true, 'display' => __('language-registry::settings.inject_head'), 'instructions' => __('language-registry::settings.inject_head_instructions')],
                    'inject_form_language' => ['type' => 'toggle', 'default' => true, 'display' => __('language-registry::settings.inject_form_language'), 'instructions' => __('language-registry::settings.inject_form_language_instructions')],
                    'share_globals' => [
                        'type' => 'grid',
                        'mode' => 'table',
                        'display' => __('language-registry::settings.share_globals'),
                        'instructions' => __('language-registry::settings.share_globals_instructions'),
                        'fields' => $this->fields([
                            'variable' => ['type' => 'text', 'display' => __('language-registry::settings.variable'), 'validate' => ['required', 'alpha_dash', 'not_in:'.$this->sharedViewNames()]],
                            'global' => ['type' => 'select', 'display' => __('language-registry::settings.global'), 'options' => $this->globalSets(), 'validate' => ['required']],
                        ]),
                    ],
                    'sitemap_changefreq' => ['type' => 'select', 'display' => __('language-registry::settings.sitemap_changefreq'), 'default' => 'monthly', 'options' => $this->changeFrequencies(), 'width' => 50],
                    'sitemap_priority' => ['type' => 'float', 'display' => __('language-registry::settings.sitemap_priority'), 'default' => 0.5, 'width' => 50],
                    'sitemap_priorities' => [
                        'type' => 'grid',
                        'mode' => 'table',
                        'display' => __('language-registry::settings.sitemap_priorities'),
                        'fields' => $this->fields([
                            'collection' => ['type' => 'collections', 'max_items' => 1, 'mode' => 'select', 'display' => __('language-registry::settings.collection'), 'validate' => ['required']],
                            'priority' => ['type' => 'float', 'display' => __('language-registry::settings.priority'), 'validate' => ['required', 'numeric', 'between:0,1']],
                        ]),
                    ],
                    'statamic_web' => ['type' => 'toggle', 'default' => true, 'display' => __('language-registry::settings.statamic_web'), 'instructions' => __('language-registry::settings.statamic_web_instructions'), 'width' => 50],
                    'web' => ['type' => 'toggle', 'default' => true, 'display' => __('language-registry::settings.web'), 'instructions' => __('language-registry::settings.web_instructions'), 'width' => 50],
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
            'instructions' => __('language-registry::settings.pairs_instructions'),
            'fields' => $this->fields([
                'base' => [...$base, 'display' => __('language-registry::settings.base'), 'validate' => ['required']],
                'language' => $language,
                'twin' => $twin,
            ]),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function tab(string $display, array $fields): array
    {
        return ['display' => $display, 'sections' => [['fields' => $this->fields($fields)]]];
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
