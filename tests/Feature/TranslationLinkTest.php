<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Rules\TranslationInOtherLanguage;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Isapp\LanguageRegistry\Translations;
use Mockery;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\StaticCaching\Invalidator;

/**
 * The two-way `translation` link: docs/specs/language-registry.md, FR-3.
 */
class TranslationLinkTest extends TestCase
{
    use BuildsLanguageContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
    }

    public function test_a_link_on_one_page_writes_the_link_back(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $uk->set('translation', $ru->id())->save();

        $this->assertSame($uk->id(), $this->fresh($ru)->get('translation'));
    }

    public function test_a_changed_link_frees_the_old_partner(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $first = $this->makeCase('cases_ru', 'ru-a');
        $second = $this->makeCase('cases_ru', 'ru-b');

        $uk->set('translation', $first->id())->save();
        $uk->set('translation', $second->id())->save();

        $this->assertNull($this->fresh($first)->get('translation'));
        $this->assertSame($uk->id(), $this->fresh($second)->get('translation'));
    }

    public function test_a_same_language_link_still_frees_the_old_partner(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $otherUk = $this->makeCase('cases', 'uk-b');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $uk->set('translation', $ru->id())->save();
        $uk->set('translation', $otherUk->id())->save();

        $this->assertNull($this->fresh($ru)->get('translation'));
        $this->assertNull($this->fresh($otherUk)->get('translation'));
    }

    public function test_a_cleared_link_frees_the_partner(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $uk->set('translation', $ru->id())->save();
        $uk->remove('translation')->save();

        $this->assertNull($this->fresh($ru)->get('translation'));
    }

    public function test_a_page_that_takes_a_linked_partner_frees_its_old_pair(): void
    {
        $first = $this->makeCase('cases', 'uk-a');
        $second = $this->makeCase('cases', 'uk-b');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $first->set('translation', $ru->id())->save();
        $second->set('translation', $ru->id())->save();

        $this->assertNull($this->fresh($first)->get('translation'));
        $this->assertSame($second->id(), $this->fresh($ru)->get('translation'));
    }

    public function test_a_same_language_link_writes_no_back_link(): void
    {
        $first = $this->makeCase('cases', 'uk-a');
        $second = $this->makeCase('cases', 'uk-b');

        $first->set('translation', $second->id())->save();

        $this->assertNull($this->fresh($second)->get('translation'));
    }

    public function test_the_rule_rejects_the_same_language_and_the_page_itself(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $otherUk = $this->makeCase('cases', 'uk-b');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $passes = fn (string $target): bool => Validator::make(
            ['translation' => [$target]],
            ['translation' => [new TranslationInOtherLanguage('cases', $uk->id())]],
        )->passes();

        $this->assertTrue($passes($ru->id()));
        $this->assertFalse($passes($otherUk->id()));
        $this->assertFalse($passes($uk->id()));
    }

    public function test_the_rule_rejects_a_pages_entry_for_a_uk_page_but_allows_the_ru_home(): void
    {
        $passes = fn (string $target): bool => Validator::make(
            ['translation' => [$target]],
            ['translation' => [new TranslationInOtherLanguage('pages', 'contacts')]],
        )->passes();

        $this->assertTrue($passes('ru'));
        $this->assertFalse($passes('home'));
    }

    public function test_the_rule_on_a_new_entry_checks_the_language_of_its_collection(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $passes = fn (string $target): bool => Validator::make(
            ['translation' => [$target]],
            ['translation' => [new TranslationInOtherLanguage('cases_ru', null)]],
        )->passes();

        $this->assertTrue($passes($uk->id()));
        $this->assertFalse($passes($ru->id()));
    }

    public function test_a_target_without_a_language_is_rejected_and_ignored(): void
    {
        Log::spy();
        Collection::make('news')->save();
        $news = $this->makeCase('news', 'n-a');
        $uk = $this->makeCase('cases', 'uk-a');

        $this->assertFalse(Validator::make(
            ['translation' => [$news->id()]],
            ['translation' => [new TranslationInOtherLanguage('cases', $uk->id())]],
        )->passes());

        $uk->set('translation', $news->id())->save();

        $this->assertNull($this->fresh($news)->get('translation'));
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'has no language'));
    }

    public function test_the_partner_page_is_invalidated_in_the_static_cache(): void
    {
        $invalidator = Mockery::spy(Invalidator::class);
        $this->app->instance(Invalidator::class, $invalidator);

        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $uk->set('translation', $ru->id())->save();

        $invalidator->shouldHaveReceived('invalidate')
            ->with(Mockery::on(fn ($entry): bool => $entry instanceof EntryContract && $entry->id() === $ru->id()));
    }

    public function test_the_field_validation_runs_the_rule(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $otherUk = $this->makeCase('cases', 'uk-b');
        $ru = $this->makeCase('cases_ru', 'ru-a');

        $hasError = fn (string $target): bool => $uk->blueprint()->fields()
            ->addValues([...$uk->data()->all(), 'translation' => [$target]])
            ->validator()
            ->withReplacements(['id' => $uk->id(), 'collection' => 'cases', 'site' => $uk->locale()])
            ->validator()
            ->errors()
            ->has('translation');

        $this->assertTrue($hasError($otherUk->id()));
        $this->assertFalse($hasError($ru->id()));
    }

    public function test_every_paired_blueprint_has_a_translation_field_that_is_not_duplicated(): void
    {
        foreach (app(Handles::class)->routableCollections() as $handle) {
            foreach (Collection::findByHandle($handle)->entryBlueprints() as $blueprint) {
                $field = $blueprint->field('translation');

                $this->assertNotNull($field, "[{$handle}.{$blueprint->handle()}] has no translation field.");
                $this->assertFalse($field->shouldBeDuplicated(), "[{$handle}.{$blueprint->handle()}] copies the link into a duplicate.");
            }
        }
    }

    public function test_publishing_one_page_invalidates_its_partner(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a', published: false);
        $this->link($uk, $ru);

        $invalidator = Mockery::spy(Invalidator::class);
        $this->app->instance(Invalidator::class, $invalidator);

        $this->fresh($ru)->published(true)->save();

        $invalidator->shouldHaveReceived('invalidate')
            ->with(Mockery::on(fn ($entry): bool => $entry instanceof EntryContract && $entry->id() === $uk->id()));
    }

    public function test_a_deleted_page_frees_its_partner(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $ru = $this->makeCase('cases_ru', 'ru-a');
        $this->link($uk, $ru);

        $invalidator = Mockery::spy(Invalidator::class);
        $this->app->instance(Invalidator::class, $invalidator);

        $this->fresh($ru)->delete();

        $this->assertNull($this->fresh($uk)->get('translation'));
        $invalidator->shouldHaveReceived('invalidate')
            ->with(Mockery::on(fn ($entry): bool => $entry instanceof EntryContract && $entry->id() === $uk->id()));
    }

    public function test_the_rule_message_comes_from_the_package_translations(): void
    {
        $uk = $this->makeCase('cases', 'uk-a');
        $otherUk = $this->makeCase('cases', 'uk-b');

        $errors = Validator::make(
            ['translation' => [$otherUk->id()]],
            ['translation' => [new TranslationInOtherLanguage('cases', $uk->id())]],
        )->errors();

        $this->assertSame('The translation must be a page in the other language.', $errors->first('translation'));

        app()->setLocale('uk');

        $this->assertSame('Переклад має бути сторінкою іншою мовою.', Validator::make(
            ['translation' => [$otherUk->id()]],
            ['translation' => [new TranslationInOtherLanguage('cases', $uk->id())]],
        )->errors()->first('translation'));
    }

    public function test_a_same_language_link_is_logged(): void
    {
        Log::spy();

        $first = $this->makeCase('cases', 'uk-a');
        $second = $this->makeCase('cases', 'uk-b');

        $first->set('translation', $second->id())->save();

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'same language'));
    }

    public function test_every_site_pair_links_both_ways_across_languages(): void
    {
        $translations = app(Translations::class);
        $linked = Entry::query()
            ->whereIn('collection', app(Handles::class)->routableCollections())
            ->whereNotNull('translation')
            ->get();

        $this->assertNotEmpty($linked);

        foreach ($linked as $entry) {
            $partner = Entry::find($translations->translationId($entry));

            $this->assertNotNull($partner, "[{$entry->id()}] links to a missing entry.");
            $this->assertSame($entry->id(), $translations->translationId($partner), "[{$partner->id()}] does not link back to [{$entry->id()}].");
            $this->assertNotSame($translations->of($entry), $translations->of($partner), "[{$entry->id()}] links to the same language.");
        }
    }
}
