<?php

namespace Isapp\LanguageRegistry\Testing;

use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;

/**
 * Checks that the content of a site matches its language registry. It is a trait for
 * a test case, so it takes Languages, Handles and Translations from the application of the test. Use it in a test
 * of the site, which reads the real content:
 *
 *     use AssertsLanguageRegistry;
 *
 *     public function test_the_content_matches_the_language_registry(): void
 *     {
 *         $this->assertLanguageRegistry();
 *     }
 *
 * Each check is also a method of its own.
 *
 * @see docs/specs/language-registry.md (FR-8)
 */
trait AssertsLanguageRegistry
{
    /**
     * Runs every check of this trait.
     */
    protected function assertLanguageRegistry(): void
    {
        $this->assertRegistryHandlesExist();
        $this->assertEveryCollectionIsInTheRegistry();
        $this->assertTaggedCollectionsHaveALanguageField();
        $this->assertTwinBlueprintsHaveTheSameFields();
        $this->assertPairedBlueprintsHaveATranslationField();
        $this->assertTranslationLinksAreReciprocal();
    }

    /**
     * Every collection, navigation and global set in the registry exists.
     */
    protected function assertRegistryHandlesExist(): void
    {
        $handles = $this->languageRegistryHandles();
        $tagged = $this->languageRegistry()->settings()->taggedCollections->all();

        foreach ([...$handles->routableCollections(), ...$tagged] as $handle) {
            $this->assertNotNull(Collection::find($handle), "Collection [{$handle}] is in the registry but does not exist.");
        }

        foreach ($handles->navigationPairs()->flatten() as $handle) {
            $this->assertNotNull(Nav::find($handle), "Navigation [{$handle}] is in the registry but does not exist.");
        }

        foreach ($handles->globalPairs()->flatten() as $handle) {
            $this->assertNotNull(GlobalSet::findByHandle($handle), "Global set [{$handle}] is in the registry but does not exist.");
        }
    }

    /**
     * Every collection of the site is routable, tagged or shared in the registry.
     */
    protected function assertEveryCollectionIsInTheRegistry(): void
    {
        $handles = $this->languageRegistryHandles();

        foreach (Collection::handles() as $handle) {
            $this->assertTrue(
                $handles->isRoutable($handle) || $handles->isTagged($handle) || $handles->isShared($handle),
                "Collection [{$handle}] is not in the language registry settings."
            );
        }
    }

    /**
     * Every blueprint of a tagged collection has a `language` field.
     */
    protected function assertTaggedCollectionsHaveALanguageField(): void
    {
        foreach ($this->languageRegistry()->settings()->taggedCollections as $handle) {
            foreach ($this->languageRegistryBlueprints($handle) as $blueprint) {
                $this->assertTrue($blueprint->hasField('language'), "Blueprint [{$handle}.{$blueprint->handle()}] has no language field.");
            }
        }
    }

    /**
     * The collections of one pair have blueprints with the same handles, fields and
     * fieldtypes in every language.
     */
    protected function assertTwinBlueprintsHaveTheSameFields(): void
    {
        $default = $this->languageRegistry()->default();

        foreach ($this->languageRegistryHandles()->collectionPairs() as $pair) {
            foreach ($pair->except($default) as $handle) {
                $this->assertSame(
                    $this->languageRegistryFieldTypes($pair->get($default)),
                    $this->languageRegistryFieldTypes($handle),
                    "The blueprints of [{$pair->get($default)}] and [{$handle}] have different fields."
                );
            }
        }
    }

    /**
     * Every blueprint of a routable collection has a `translation` field that a
     * duplicate of the entry does not copy.
     */
    protected function assertPairedBlueprintsHaveATranslationField(): void
    {
        foreach ($this->languageRegistryHandles()->routableCollections() as $handle) {
            foreach ($this->languageRegistryBlueprints($handle) as $blueprint) {
                $field = $blueprint->field('translation');

                $this->assertNotNull($field, "[{$handle}.{$blueprint->handle()}] has no translation field.");
                $this->assertFalse($field->shouldBeDuplicated(), "[{$handle}.{$blueprint->handle()}] copies the translation link into a duplicate.");
            }
        }
    }

    /**
     * Every `translation` link points to an existing entry in another language that
     * links back. A default-language entry lists one entry per language; an entry of
     * another language links one entry.
     */
    protected function assertTranslationLinksAreReciprocal(): void
    {
        $handles = $this->languageRegistryHandles();
        $translations = $this->languageRegistryTranslations();

        // An empty whereIn() matches every collection in Statamic.
        if ($handles->routableCollections() === []) {
            $this->addToAssertionCount(1);

            return;
        }

        $linked = Entry::query()
            ->whereIn('collection', $handles->routableCollections())
            ->whereNotNull('translation')
            ->get();

        foreach ($linked as $entry) {
            $partners = collect($translations->translationIds($entry))->map(fn (string $id) => Entry::find($id));

            foreach ($partners as $partner) {
                $this->assertNotNull($partner, "[{$entry->id()}] links to a missing entry.");
                $this->assertContains($entry->id(), $translations->translationIds($partner), "[{$partner->id()}] does not link back to [{$entry->id()}].");
                $this->assertNotSame($translations->of($entry), $translations->of($partner), "[{$entry->id()}] links to the same language.");
            }

            $languages = $partners->map(fn ($partner): ?string => $translations->of($partner));
            $this->assertTrue($languages->duplicates()->isEmpty(), "[{$entry->id()}] lists two entries in one language.");
            $this->assertTrue($languages->count() === 1 || $this->languageRegistry()->isDefault((string) $translations->of($entry)), "[{$entry->id()}] links more than one entry.");
        }
    }

    /**
     * The field handle => fieldtype map of every blueprint of a collection, keyed by
     * blueprint handle.
     *
     * @return array<string, array<string, string>>
     */
    private function languageRegistryFieldTypes(string $collection): array
    {
        $found = Collection::find($collection);
        $this->assertNotNull($found, "Collection [{$collection}] is in the registry but does not exist.");

        // A collection without blueprint files gets a fallback blueprint named after the
        // collection (`news`, `news_ru`), so those compare under one key.
        $fallback = Blueprint::in('collections/'.$collection)->isEmpty();

        return collect($this->languageRegistryBlueprints($collection))
            ->mapWithKeys(fn ($blueprint) => [
                ($fallback ? '(fallback)' : $blueprint->handle()) => $blueprint->fields()->all()->map(fn ($field) => $field->type())->sortKeys()->all(),
            ])
            ->sortKeys()
            ->all();
    }

    /**
     * The entry blueprints of a collection with the fields the addon ensures at
     * runtime. entryBlueprints() does not fire EntryBlueprintFound; entryBlueprint()
     * does.
     *
     * @return list<\Statamic\Fields\Blueprint>
     */
    private function languageRegistryBlueprints(string $handle): array
    {
        $collection = Collection::findByHandle($handle);

        if ($collection === null) {
            return [];
        }

        return $collection->entryBlueprints()
            ->map(fn ($blueprint) => $collection->entryBlueprint($blueprint->handle()))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The Languages of the application under test.
     */
    private function languageRegistry(): Languages
    {
        return $this->app->make(Languages::class);
    }

    /**
     * The Handles of the application under test.
     */
    private function languageRegistryHandles(): Handles
    {
        return $this->app->make(Handles::class);
    }

    /**
     * The Translations of the application under test.
     */
    private function languageRegistryTranslations(): Translations
    {
        return $this->app->make(Translations::class);
    }
}
