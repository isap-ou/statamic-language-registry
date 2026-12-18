<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Isapp\LanguageRegistry\Rules\TranslationInOtherLanguage;
use Isapp\LanguageRegistry\Support\StructureMirror;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Collection;

/**
 * The translation group of three languages: the default-language page lists one page
 * per other language, each of them links the default-language page:
 * docs/specs/language-registry.md, FR-3.
 */
class TranslationGroupTest extends TestCase
{
    use BuildsLanguageContent;

    private EntryContract $uk;

    private EntryContract $ru;

    private EntryContract $be;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
        $this->addBelarusian();
        $this->uk = $this->makeCase('cases', 'uk');
        $this->ru = $this->makeCase('cases_ru', 'ru');
        $this->be = $this->makeCase('cases_be', 'be');
    }

    public function test_a_list_on_the_default_page_links_every_twin_back(): void
    {
        $this->uk->set('translation', [$this->ru->id(), $this->be->id()])->save();

        $this->assertSame($this->uk->id(), $this->fresh($this->ru)->get('translation'));
        $this->assertSame($this->uk->id(), $this->fresh($this->be)->get('translation'));
        $this->assertSame([$this->ru->id(), $this->be->id()], $this->fresh($this->uk)->get('translation'));
    }

    public function test_a_twin_joins_the_group_and_the_other_twin_stays(): void
    {
        $this->uk->set('translation', $this->ru->id())->save();

        $this->be->set('translation', $this->uk->id())->save();

        $this->assertSame([$this->ru->id(), $this->be->id()], $this->fresh($this->uk)->get('translation'));
        $this->assertSame($this->uk->id(), $this->fresh($this->ru)->get('translation'));
    }

    public function test_a_twin_replaces_the_member_of_its_language(): void
    {
        $this->uk->set('translation', [$this->ru->id(), $this->be->id()])->save();
        $otherRu = $this->makeCase('cases_ru', 'ru-b');

        $otherRu->set('translation', $this->uk->id())->save();

        $this->assertNull($this->fresh($this->ru)->get('translation'));
        $this->assertSame([$this->be->id(), $otherRu->id()], $this->fresh($this->uk)->get('translation'));
    }

    public function test_a_twin_that_moves_to_another_default_page_leaves_the_old_group(): void
    {
        $this->uk->set('translation', [$this->ru->id(), $this->be->id()])->save();
        $otherUk = $this->makeCase('cases', 'uk-b');

        $this->be->set('translation', $otherUk->id())->save();

        $this->assertSame($this->ru->id(), $this->fresh($this->uk)->get('translation'));
        $this->assertSame($this->be->id(), $this->fresh($otherUk)->get('translation'));
    }

    public function test_a_twin_left_out_of_the_list_loses_its_link(): void
    {
        $this->uk->set('translation', [$this->ru->id(), $this->be->id()])->save();

        $this->uk->set('translation', [$this->ru->id()])->save();

        $this->assertNull($this->fresh($this->be)->get('translation'));
        $this->assertSame($this->uk->id(), $this->fresh($this->ru)->get('translation'));
    }

    public function test_a_cleared_or_deleted_twin_leaves_the_list(): void
    {
        $this->uk->set('translation', [$this->ru->id(), $this->be->id()])->save();

        $this->be->remove('translation')->save();
        $this->assertSame($this->ru->id(), $this->fresh($this->uk)->get('translation'));

        $this->fresh($this->ru)->delete();
        $this->assertNull($this->fresh($this->uk)->get('translation'));
    }

    public function test_the_rule_allows_one_page_per_language_and_a_twin_links_only_the_default_language(): void
    {
        $otherRu = $this->makeCase('cases_ru', 'ru-b');
        $passes = fn (string $collection, ?string $id, array $targets): bool => Validator::make(
            ['translation' => $targets],
            ['translation' => [new TranslationInOtherLanguage($collection, $id)]],
        )->passes();

        $this->assertTrue($passes('cases', $this->uk->id(), [$this->ru->id(), $this->be->id()]));
        $this->assertFalse($passes('cases', $this->uk->id(), [$this->ru->id(), $otherRu->id()]));
        $this->assertTrue($passes('cases_be', $this->be->id(), [$this->uk->id()]));
        $this->assertFalse($passes('cases_be', $this->be->id(), [$this->ru->id()]));
    }

    public function test_the_structure_mirror_finds_the_twin_of_each_language_in_the_group(): void
    {
        $this->uk->set('translation', [$this->ru->id(), $this->be->id()])->save();
        $mirror = $this->app->make(StructureMirror::class);

        $this->assertSame($this->be->id(), $mirror->twinId($this->uk->id(), 'be'));
        $this->assertSame($this->ru->id(), $mirror->twinId($this->uk->id(), 'ru'));
        $this->assertSame($this->uk->id(), $mirror->twinId($this->be->id(), 'uk'));
    }

    public function test_the_default_page_may_list_a_page_per_other_language(): void
    {
        $this->assertSame(2, Collection::findByHandle('cases')->entryBlueprint()->field('translation')->get('max_items'));
        $this->assertSame(1, Collection::findByHandle('cases_be')->entryBlueprint()->field('translation')->get('max_items'));
    }
}
