<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Scopes\Untranslated;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Entry;

/**
 * The filter lists the entries without a translation: docs/specs/language-registry.md, FR-16.
 */
class UntranslatedFilterTest extends TestCase
{
    use BuildsLanguageContent;

    public function test_it_lists_entries_without_a_translation_or_with_a_draft_one(): void
    {
        $this->buildSite();
        $linked = $this->makeCase('cases', 'linked');
        $this->link($linked, $this->makeCase('cases_ru', 'linked'));
        $draft = $this->makeCase('cases', 'draft');
        $this->link($draft, $this->makeCase('cases_ru', 'draft', published: false));
        $alone = $this->makeCase('cases', 'alone');

        $this->assertSame([$alone->id()], $this->filter('missing'));
        $this->assertSame([$draft->id()], $this->filter('draft'));
    }

    public function test_with_three_languages_a_group_without_one_language_is_missing(): void
    {
        $this->buildSite();
        $this->addBelarusian();
        [$full] = $this->makeGroup();
        [$draft] = $this->makeGroup(bePublished: false);
        $half = $this->makeCase('cases', 'half');
        $this->link($half, $this->makeCase('cases_ru', 'half'));

        $this->assertSame([$half->id()], $this->filter('missing'));
        $this->assertSame([$draft->id()], $this->filter('draft'));
        $this->assertNotContains($full->id(), [...$this->filter('missing'), ...$this->filter('draft')]);
    }

    public function test_it_shows_only_in_the_listing_of_a_paired_collection(): void
    {
        $this->assertTrue($this->app->make(Untranslated::class)->context(['collection' => 'cases'])->visibleTo('entries'));
        $this->assertFalse($this->app->make(Untranslated::class)->context(['collection' => 'reviews'])->visibleTo('entries'));
        $this->assertFalse($this->app->make(Untranslated::class)->context(['collection' => 'cases'])->visibleTo('entries-fieldtype'));
    }

    /**
     * @return list<string>
     */
    private function filter(string $value): array
    {
        $query = Entry::query()->where('collection', 'cases');
        $this->app->make(Untranslated::class)->context(['collection' => 'cases'])->apply($query, ['translation' => $value]);

        return $query->get()->map->id()->values()->all();
    }
}
