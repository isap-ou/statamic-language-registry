<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\LanguageFilter;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Entry;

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
}
