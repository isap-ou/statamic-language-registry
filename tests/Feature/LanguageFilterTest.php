<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\LanguageFilter;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Entry;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Fields\Values;

/**
 * Pages show only the tagged entries of their language:
 * docs/specs/language-registry.md, FR-5.
 */
class LanguageFilterTest extends TestCase
{
    use BuildsLanguageContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSite();
    }

    public function test_pages_show_only_their_language(): void
    {
        $this->get('/')->assertOk()->assertSee(self::UK_REVIEW)->assertDontSee(self::RU_REVIEW);
        $this->get('/ru')->assertOk()->assertSee(self::RU_REVIEW)->assertDontSee(self::UK_REVIEW);
        $this->get('/ru/contacts')->assertOk()->assertSee(self::RU_REVIEW)->assertDontSee(self::UK_REVIEW);
    }

    public function test_the_rule_per_kind_of_entry(): void
    {
        $filter = app(LanguageFilter::class);
        $ukPage = Entry::find('contacts');
        $untagged = Entry::make()->collection('reviews')->data(['content' => 'text']);

        $this->assertTrue($filter->keeps($ukPage, 'uk'));
        $this->assertFalse($filter->keeps($ukPage, 'ru'));
        $this->assertTrue($filter->keeps($untagged, 'uk'));
        $this->assertFalse($filter->keeps($untagged, 'ru'));
        $this->assertTrue($filter->keeps('not an entry', 'ru'));
    }

    public function test_filter_reindexes_the_kept_entries(): void
    {
        $kept = app(LanguageFilter::class)->filter([Entry::find('review-uk'), Entry::find('review-ru')], 'ru');

        $this->assertSame(['review-ru'], $kept->map->id()->all());
    }

    private const ENTRIES = ['handle' => 'reviews', 'field' => ['type' => 'entries']];

    public function test_values_drop_the_ids_of_another_language(): void
    {
        $values = $this->filtered(['reviews' => [['type' => 'entries'], ['review-uk', 'review-ru']]], 'ru');

        $this->assertSame(['review-ru'], $values->getProxiedInstance()->get('reviews')->raw());
        $this->assertSame(['review-ru'], $values->getProxiedInstance()->get('reviews')->value()->get()->map->id()->all());
    }

    public function test_a_dropped_single_id_never_takes_the_field_default(): void
    {
        $values = $this->filtered(['review' => [['type' => 'entries', 'max_items' => 1, 'default' => 'review-ru'], 'review-ru']], 'uk');

        $this->assertSame([], $values->getProxiedInstance()->get('review')->raw());
        $this->assertNull($values->getProxiedInstance()->get('review')->value());
    }

    public function test_values_walk_replicator_grid_and_group_rows(): void
    {
        $values = $this->filtered([
            'blocks' => [['type' => 'replicator', 'sets' => ['quotes' => ['fields' => [self::ENTRIES]]]], [['type' => 'quotes', 'reviews' => ['review-uk', 'review-ru']]]],
            'grouped' => [['type' => 'replicator', 'sets' => ['main' => ['display' => 'Main', 'sets' => ['quotes' => ['fields' => [self::ENTRIES]]]]]], [['type' => 'quotes', 'reviews' => ['review-ru']]]],
            'rows' => [['type' => 'grid', 'fields' => [self::ENTRIES]], [['reviews' => ['review-uk', 'review-ru']]]],
            'box' => [['type' => 'group', 'fields' => [self::ENTRIES]], ['reviews' => ['review-uk', 'review-ru']]],
        ], 'uk');

        $this->assertSame(['review-uk'], $values->getProxiedInstance()->get('blocks')->raw()[0]['reviews']);
        $this->assertSame([], $values->getProxiedInstance()->get('grouped')->raw()[0]['reviews']);
        $this->assertSame(['review-uk'], $values->getProxiedInstance()->get('rows')->raw()[0]['reviews']);
        $this->assertSame(['review-uk'], $values->getProxiedInstance()->get('box')->raw()['reviews']);
    }

    public function test_values_walk_bard_sets_of_every_shape(): void
    {
        $bard = ['type' => 'bard', 'sets' => ['quotes' => ['fields' => [self::ENTRIES]]]];
        $paragraph = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Text']]];
        $values = $this->filtered([
            'body' => [$bard, [['type' => 'set', 'attrs' => ['id' => 'a', 'values' => ['type' => 'quotes', 'reviews' => ['review-uk', 'review-ru']]]], $paragraph]],
            'legacy' => [$bard, [['type' => 'quotes', 'reviews' => ['review-uk', 'review-ru']], ['type' => 'text', 'text' => '<p>Text</p>']]],
            'html' => [$bard, '<p>Text</p>'],
        ], 'uk');

        $this->assertSame(['review-uk'], $values->getProxiedInstance()->get('body')->raw()[0]['attrs']['values']['reviews']);
        $this->assertSame($paragraph, $values->getProxiedInstance()->get('body')->raw()[1]);
        $this->assertSame(['review-uk'], $values->getProxiedInstance()->get('legacy')->raw()[0]['reviews']);
        $this->assertSame('<p>Text</p>', $values->getProxiedInstance()->get('html')->raw());
    }

    public function test_values_keep_the_translation_field(): void
    {
        $values = $this->values(['translation' => [['type' => 'entries'], ['review-ru']]]);

        $this->assertSame($values, app(LanguageFilter::class)->values($values, 'uk'));
    }

    public function test_values_with_nothing_to_drop_stay_the_same_objects(): void
    {
        $values = $this->values(['reviews' => [['type' => 'entries'], ['review-ru']], 'title' => [['type' => 'text'], 'Text']]);
        $changed = $this->values(['reviews' => [['type' => 'entries'], ['review-uk', 'review-ru']], 'title' => [['type' => 'text'], 'Text']]);
        $filtered = app(LanguageFilter::class)->values($changed, 'ru');

        $this->assertSame($values, app(LanguageFilter::class)->values($values, 'ru'));
        $this->assertSame($changed->getProxiedInstance()->get('title'), $filtered->getProxiedInstance()->get('title'));
    }

    public function test_a_rebuilt_value_keeps_its_shallow_flag(): void
    {
        $value = $this->values(['reviews' => [['type' => 'entries'], ['review-uk', 'review-ru']]])->getProxiedInstance()->get('reviews')->shallow();
        $filtered = app(LanguageFilter::class)->values(new Values(['reviews' => $value]), 'ru')->getProxiedInstance()->get('reviews');

        $this->assertTrue((fn (): bool => $this->shallow)->call($filtered));
    }

    public function test_a_dropped_entry_writes_one_debug_line(): void
    {
        Log::spy();

        $this->filtered(['reviews' => [['type' => 'entries'], ['review-uk', 'review-ru']]], 'ru');

        Log::shouldHaveReceived('debug')->once()->withArgs(fn (string $message, array $context): bool => $context['entry'] === 'review-uk' && $context['page_language'] === 'ru');
    }

    /**
     * @param  array<string, array{0: array<string, mixed>, 1: mixed}>  $fields  handle => [config, raw value]
     */
    private function filtered(array $fields, string $language): Values
    {
        return app(LanguageFilter::class)->values($this->values($fields), $language);
    }

    /**
     * @param  array<string, array{0: array<string, mixed>, 1: mixed}>  $fields  handle => [config, raw value]
     */
    private function values(array $fields): Values
    {
        return new Values(collect($fields)->map(function (array $field, string $handle): Value {
            $fieldtype = (new Field($handle, $field[0]))->fieldtype();

            return new Value($field[1], $handle, $fieldtype);
        }));
    }
}
