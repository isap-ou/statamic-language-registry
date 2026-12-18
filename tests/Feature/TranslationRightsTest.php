<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\Concerns\MakesEditors;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Collection;

/**
 * A CP save may change the link of another entry only with the edit right on that
 * entry: docs/specs/language-registry.md, FR-3.
 */
class TranslationRightsTest extends TestCase
{
    use BuildsLanguageContent;
    use MakesEditors;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
    }

    public function test_an_editor_cannot_link_to_an_entry_they_may_not_edit(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');
        $this->actingAs($this->editor(['edit cases entries']));

        $errors = $this->errors($uk, [$ru->id()]);

        $this->assertNotNull($errors);
        $this->assertStringContainsString('Case ru-a', $errors);
    }

    public function test_an_editor_cannot_clear_a_link_into_an_entry_they_may_not_edit(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');
        $this->link($uk, $ru);
        $this->actingAs($this->editor(['edit cases entries']));

        $this->assertNotNull($this->errors($this->fresh($uk), []));
        $this->assertNotNull($this->errors($this->fresh($uk), null));
    }

    public function test_an_editor_cannot_take_a_target_from_a_partner_they_may_not_edit(): void
    {
        Collection::make('cases_be')->routes('be/cases/{slug}')->save();
        $this->changeSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
            'collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'cases', 'language' => 'be']],
        ]);
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');
        $be = $this->makeCase('cases_be', 'be-a');
        $this->link($uk, $ru);
        $this->actingAs($this->editor(['edit cases_be entries', 'edit cases entries']));

        $errors = $this->errors($be, [$uk->id()]);

        $this->assertNotNull($errors);
        $this->assertStringContainsString('Case ru-a', $errors);
    }

    public function test_an_editor_with_the_rights_on_both_entries_links_them(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');
        $this->actingAs($this->editor(['edit cases entries', 'edit cases_ru entries']));

        $this->assertNull($this->errors($uk, [$ru->id()]));

        $uk->set('translation', $ru->id())->save();
        $this->assertSame($uk->id(), $this->fresh($ru)->get('translation'));
    }

    /**
     * The errors of the `translation` field when the entry is saved with this value,
     * as the CP checks them; null without errors.
     */
    private function errors(EntryContract $entry, mixed $value): ?string
    {
        $errors = $entry->blueprint()->fields()
            ->addValues([...$entry->data()->all(), 'translation' => $value])
            ->validator()
            ->withReplacements(['id' => $entry->id(), 'collection' => $entry->collectionHandle(), 'site' => $entry->locale()])
            ->validator()
            ->errors();

        return $errors->has('translation') ? implode(' ', $errors->get('translation')) : null;
    }
}
