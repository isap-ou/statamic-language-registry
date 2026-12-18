<?php

namespace Isapp\LanguageRegistry\Listeners;

use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Rules\TranslationInOtherLanguage;
use Isapp\LanguageRegistry\Translations;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Fields\Blueprint;
use Statamic\Support\Str;

/**
 * Adds the language fields to entry blueprints at runtime, so nobody edits a blueprint:
 * - a paired collection gets the `translation` field (an entry of the twin collections,
 *   one per twin on a default collection, else one; not copied into a duplicate; checked by the TranslationInOtherLanguage rule);
 * - a tagged collection gets the `language` select (the language keys, default = the
 *   default language).
 * Both go to the `sidebar` tab, also in a blueprint without one.
 *
 * A field that the blueprint already has stays as it is (for example the imported
 * fieldset `language-registry::translation`). The blueprint editor of the CP shows
 * the ensured field; a save there writes it into the blueprint file, and from then on
 * the field of the file wins. Another addon that rewrites the blueprint after this
 * listener can drop the fields.
 *
 * @see docs/specs/language-registry.md (FR-11)
 */
class EnsureLanguageFields
{
    /**
     * The tab of the fields: the CP shows the `sidebar` tab next to the other tabs, with
     * slug, date and status. Statamic adds the tab when the blueprint has none.
     */
    private string $sidebar = 'sidebar';

    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
        private readonly Translations $translations,
    ) {}

    public function handle(EntryBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;
        $namespace = (string) $blueprint->namespace();

        if (! str_starts_with($namespace, 'collections.')) {
            return;
        }

        $collection = Str::after($namespace, 'collections.');

        if ($this->handles->isRoutable($collection) && ! $blueprint->hasField('translation')) {
            $blueprint->ensureField('translation', $this->translationField($collection), $this->sidebar);
        } elseif ($this->handles->isRoutable($collection) && $this->needsSize($blueprint, $collection)) {
            // A field from the blueprint file or the fieldset: only the size follows the languages.
            $blueprint->ensureFieldHasConfig('translation', ['max_items' => $this->maxItems($collection)]);
        }

        if ($this->handles->isTagged($collection) && ! $blueprint->hasField('language')) {
            $blueprint->ensureField('language', $this->languageField(), $this->sidebar);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function translationField(string $collection): array
    {
        return [
            'type' => 'entries',
            'display' => __('language-registry::fields.translation'),
            'instructions' => __('language-registry::fields.translation_instructions'),
            'max_items' => $this->maxItems($collection),
            'mode' => 'default',
            'create' => false,
            'duplicate' => false,
            'collections' => $this->targetCollections($collection),
            'validate' => ['new \\'.TranslationInOtherLanguage::class.'({collection}, {id})'],
        ];
    }

    /**
     * True for an `entries` field of another size. The field this listener added has the
     * right size already (Statamic keeps it apart from the tabs of the blueprint).
     */
    private function needsSize(Blueprint $blueprint, string $collection): bool
    {
        $field = $blueprint->field('translation');

        return $field?->type() === 'entries' && $field->get('max_items') !== $this->maxItems($collection);
    }

    /**
     * How many entries the field holds: a default collection lists one entry per other
     * language with a twin, a twin links one default-language entry.
     */
    private function maxItems(string $collection): int
    {
        if (! $this->languages->isDefault($this->handles->collectionLanguage($collection))) {
            return 1;
        }

        $base = (string) $this->handles->baseCollection($collection);

        return max(1, $this->handles->collectionPairs()->get($base)?->except($this->languages->default())->count() ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function languageField(): array
    {
        return [
            'type' => 'select',
            'display' => __('language-registry::fields.language'),
            'options' => $this->languages->settings()->languages->map->name->all(),
            'default' => $this->languages->default(),
        ];
    }

    /**
     * The collections a translation may come from. A link joins a page of the default
     * language and its twin, so a default collection gets the twins of all other
     * languages that have one and a twin gets the default collection. The collection itself too when
     * it holds the home of another language (the `/ru` entry inside `pages`).
     *
     * @return list<string>
     */
    private function targetCollections(string $collection): array
    {
        $own = $this->handles->collectionLanguage($collection);
        $base = (string) $this->handles->baseCollection($collection);
        $linked = $this->languages->isDefault($own) ? $this->languages->others($own) : [$this->languages->default()];
        $holdsAHome = collect($this->languages->others($own))
            ->contains(fn (string $language): bool => $this->translations->home($language)?->collectionHandle() === $collection);

        return collect($linked)
            ->map(fn (string $language): ?string => $this->handles->collectionPairs()->get($base)?->get($language))
            ->filter()
            ->when($holdsAHome, fn ($targets) => $targets->push($collection))
            ->unique()
            ->values()
            ->all();
    }
}
