<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Isapp\LanguageRegistry\Testing\AssertsLanguageRegistry;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use PHPUnit\Framework\AssertionFailedError;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Collection;

/**
 * The testing trait passes on matching content and fails on each kind of mismatch:
 * docs/specs/language-registry.md, FR-8.
 */
class AssertsLanguageRegistryTest extends TestCase
{
    use AssertsLanguageRegistry;
    use BuildsLanguageContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
    }

    public function test_it_passes_on_content_that_matches_the_registry(): void
    {
        $this->assertLanguageRegistry();
    }

    public function test_it_fails_on_a_missing_navigation(): void
    {
        $this->changeSettings(['navigation_pairs' => [['base' => 'main', 'language' => 'ru', 'twin' => 'missing_ru']]]);

        $this->assertFailsWith('Navigation [missing_ru]', fn () => $this->assertRegistryHandlesExist());
    }

    public function test_it_fails_on_a_collection_outside_the_registry(): void
    {
        Collection::make('news')->save();

        $this->assertFailsWith('Collection [news] is not in', fn () => $this->assertEveryCollectionIsInTheRegistry());
    }

    public function test_it_fails_on_twins_with_different_fields(): void
    {
        $this->useRegistry([['base' => 'cases', 'language' => 'ru', 'twin' => 'reviews']]);

        $this->assertFailsWith('The blueprints of [cases] and [reviews] have different fields', fn () => $this->assertTwinBlueprintsHaveTheSameFields());
    }

    public function test_the_ensured_fields_count_for_a_collection_set_up_in_the_cp(): void
    {
        Collection::make('news')->save();
        Collection::make('news_ru')->save();
        Collection::make('testimonials')->save();
        $this->changeSettings([
            'collection_pairs' => [['base' => 'news', 'language' => 'ru']],
            'tagged_collections' => ['testimonials'],
        ]);

        $this->assertPairedBlueprintsHaveATranslationField();
        $this->assertTaggedCollectionsHaveALanguageField();
        $this->assertTwinBlueprintsHaveTheSameFields();
    }

    public function test_it_fails_on_a_paired_blueprint_without_a_translation_field(): void
    {
        $this->useRegistry([['base' => 'cases', 'language' => 'ru', 'twin' => 'reviews']]);
        $this->dropEnsuredFields();

        $this->assertFailsWith('[reviews.review] has no translation field', fn () => $this->assertPairedBlueprintsHaveATranslationField());
    }

    public function test_it_fails_on_a_translation_field_that_a_duplicate_copies(): void
    {
        Event::listen(EntryBlueprintFound::class, function (EntryBlueprintFound $event): void {
            if ($event->blueprint->hasField('translation')) {
                $event->blueprint->ensureFieldHasConfig('translation', ['duplicate' => true]);
            }
        });

        $this->assertFailsWith('copies the translation link into a duplicate', fn () => $this->assertPairedBlueprintsHaveATranslationField());
    }

    public function test_it_passes_on_a_group_and_fails_on_a_list_that_a_twin_does_not_link_back(): void
    {
        $this->addBelarusian();
        [$uk, , $be] = $this->makeGroup();

        $this->assertTranslationLinksAreReciprocal();

        $be->remove('translation')->saveQuietly();
        $this->assertFailsWith('does not link back', fn () => $this->assertTranslationLinksAreReciprocal());
    }

    public function test_it_fails_on_a_one_way_link(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $uk->set('translation', $ru->id())->saveQuietly();

        $this->assertFailsWith('does not link back', fn () => $this->assertTranslationLinksAreReciprocal());
    }

    public function test_it_fails_on_a_missing_collection_or_global_set(): void
    {
        $this->changeSettings(['global_pairs' => [['base' => 'site_settings', 'language' => 'ru', 'twin' => 'missing_settings']]]);

        $this->assertFailsWith('Global set [missing_settings]', fn () => $this->assertRegistryHandlesExist());

        $this->useRegistry([['base' => 'cases', 'language' => 'ru', 'twin' => 'missing_ru']]);

        $this->assertFailsWith('Collection [missing_ru]', fn () => $this->assertRegistryHandlesExist());
    }

    public function test_it_fails_on_a_tagged_collection_without_a_language_field(): void
    {
        $this->changeSettings(['tagged_collections' => ['cases']]);
        $this->dropEnsuredFields();

        $this->assertFailsWith('has no language field', fn () => $this->assertTaggedCollectionsHaveALanguageField());
    }

    public function test_it_fails_on_a_link_to_a_missing_entry(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $uk->set('translation', 'gone')->saveQuietly();

        $this->assertFailsWith('links to a missing entry', fn () => $this->assertTranslationLinksAreReciprocal());
    }

    public function test_it_fails_on_a_link_in_the_same_language(): void
    {
        $first = $this->makeCase('cases', 'first');
        $second = $this->makeCase('cases', 'second');
        $first->set('translation', $second->id())->saveQuietly();
        $second->set('translation', $first->id())->saveQuietly();

        $this->assertFailsWith('links to the same language', fn () => $this->assertTranslationLinksAreReciprocal());
    }

    public function test_an_empty_registry_checks_no_links(): void
    {
        $uk = $this->makeCase('cases', 'uk');
        $uk->set('translation', 'gone')->saveQuietly();
        $this->useRegistry([]);

        $this->assertTranslationLinksAreReciprocal();
    }

    /**
     * Uses the test registry with other collection pairs.
     *
     * @param  list<array<string, mixed>>  $collectionPairs  rows of the `collection_pairs` grid
     */
    private function useRegistry(array $collectionPairs): void
    {
        $this->changeSettings(['collection_pairs' => $collectionPairs]);
    }

    private function assertFailsWith(string $message, \Closure $check): void
    {
        try {
            $check();
        } catch (AssertionFailedError $failure) {
            $this->assertStringContainsString($message, $failure->getMessage());

            return;
        }

        $this->fail("The check passed, but it must fail with [{$message}].");
    }

    /**
     * Another addon can drop the fields that this addon ensures. Without the listeners
     * of EntryBlueprintFound, a blueprint has only the fields of its file.
     */
    private function dropEnsuredFields(): void
    {
        Event::forget(EntryBlueprintFound::class);
    }
}
