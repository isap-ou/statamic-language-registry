<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Rules\TranslationInOtherLanguage;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

/**
 * The language fields come without a blueprint edit: docs/specs/language-registry.md, FR-11.
 */
class EnsuredFieldsTest extends TestCase
{
    use BuildsLanguageContent;

    public function test_a_paired_collection_gets_the_translation_field(): void
    {
        Collection::make('news')->save();
        Collection::make('news_ru')->save();
        $this->changeSettings(['collection_pairs' => [['base' => 'news', 'language' => 'ru']]]);

        $field = Collection::findByHandle('news')->entryBlueprint()->field('translation');

        $this->assertNotNull($field);
        $this->assertSame('entries', $field->type());
        $this->assertSame(['news_ru'], $field->get('collections'));
        $this->assertSame(1, $field->get('max_items'));
        $this->assertFalse($field->shouldBeDuplicated());
        $this->assertStringContainsString(TranslationInOtherLanguage::class, implode(' ', $field->rules()['translation']));

        $this->assertSame(['news'], Collection::findByHandle('news_ru')->entryBlueprint()->field('translation')->get('collections'));
    }

    public function test_a_language_without_a_twin_of_the_collection_adds_no_target(): void
    {
        Collection::make('news')->save();
        Collection::make('news_ru')->save();
        $this->changeSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'prefix' => 'be']],
            'collection_pairs' => [['base' => 'news', 'language' => 'ru']],
        ]);

        $this->assertSame(['news_ru'], Collection::findByHandle('news')->entryBlueprint()->field('translation')->get('collections'));
    }

    public function test_the_collection_with_the_home_of_another_language_may_link_to_itself(): void
    {
        Collection::make('news')->routes('{slug}')->save();
        Entry::make()->id('news-ru-home')->collection('news')->slug('ru')->data(['title' => 'Главная'])->save();
        $this->changeSettings(['collection_pairs' => [['base' => 'news', 'language' => 'ru']]]);

        $this->assertSame(['news_ru', 'news'], Collection::findByHandle('news')->entryBlueprint()->field('translation')->get('collections'));
    }

    public function test_a_tagged_collection_gets_the_language_field(): void
    {
        Collection::make('testimonials')->save();
        $this->changeSettings(['tagged_collections' => ['testimonials']]);

        $field = Collection::findByHandle('testimonials')->entryBlueprint()->field('language');

        $this->assertSame('select', $field->type());
        $this->assertSame(['uk' => 'Українська', 'ru' => 'Русский'], $field->get('options'));
        $this->assertSame('uk', $field->defaultValue());
    }

    public function test_the_fields_go_into_the_sidebar_also_when_the_blueprint_has_none(): void
    {
        Collection::make('news')->save();
        Collection::make('news_ru')->save();
        Collection::make('testimonials')->save();
        $this->changeSettings([
            'collection_pairs' => [['base' => 'news', 'language' => 'ru']],
            'tagged_collections' => ['testimonials'],
        ]);

        $this->assertSame(['main' => ['title'], 'sidebar' => ['translation']], $this->sidebarlessBlueprintFields('news'));
        $this->assertSame(['main' => ['title'], 'sidebar' => ['language']], $this->sidebarlessBlueprintFields('testimonials'));
    }

    public function test_a_field_the_blueprint_has_stays(): void
    {
        Collection::make('cases')->save();

        $field = Collection::findByHandle('cases')->entryBlueprint()->field('translation');

        $this->assertSame('Case translation', $field->display());
        $this->assertSame(['cases_ru'], $field->get('collections'));
        $this->assertSame(['uk' => 'UA', 'ru' => 'RU'], $this->reviewsLanguageOptions());
    }

    public function test_an_unpaired_collection_gets_no_field(): void
    {
        Collection::make('team')->save();

        $this->assertFalse(Collection::findByHandle('team')->entryBlueprint()->hasField('translation'));
        $this->assertFalse(Collection::findByHandle('team')->entryBlueprint()->hasField('language'));
    }

    /**
     * @return array<string, string>
     */
    private function reviewsLanguageOptions(): array
    {
        Collection::make('reviews')->save();

        return Collection::findByHandle('reviews')->entryBlueprint()->field('language')->get('options');
    }

    /**
     * Fires EntryBlueprintFound for a blueprint with only a `main` tab and gives the
     * field handles of each tab after the listener ran.
     *
     * @return array<string, list<string>>
     */
    private function sidebarlessBlueprintFields(string $collection): array
    {
        $blueprint = Blueprint::make('article')
            ->setNamespace('collections.'.$collection)
            ->setContents(['tabs' => ['main' => ['sections' => [['fields' => [['handle' => 'title', 'field' => ['type' => 'text']]]]]]]]);

        event(new EntryBlueprintFound($blueprint));

        return $blueprint->tabs()
            ->map(fn ($tab): array => $tab->fields()->all()->keys()->all())
            ->all();
    }
}
