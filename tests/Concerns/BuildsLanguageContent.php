<?php

namespace Isapp\LanguageRegistry\Tests\Concerns;

use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;

/**
 * The content of the test site, built in the stache of one test.
 *
 * - `pages` (structured): the uk home `/`, `/contacts` and the ru home `/ru`.
 * - `pages_ru`: `/ru/contacts` (linked to `/contacts`).
 * - `cases` / `cases_ru`: empty; tests add entries with makeCase().
 * - `reviews`: one uk and one ru review (tagged by `language`).
 * - globals `site_settings` / `site_settings_ru`, navigations `main` / `main_ru`.
 */
trait BuildsLanguageContent
{
    public const UK_REVIEW = 'Дуже дякую за допомогу.';

    public const RU_REVIEW = 'Большое спасибо за помощь.';

    protected function buildSite(bool $ruHomePublished = true): void
    {
        Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['root' => true])->template('page')->save();
        Collection::make('pages_ru')->routes('ru/{slug}')->template('page')->save();
        Collection::make('cases')->routes('cases/{slug}')->template('page')->save();
        Collection::make('cases_ru')->routes('ru/cases/{slug}')->template('page')->save();
        Collection::make('reviews')->save();

        $this->entry('pages', 'home', 'home', 'Головна');
        $this->entry('pages', 'contacts', 'contacts', 'Контакти');
        $this->entry('pages', 'ru', 'ru', 'Главная', $ruHomePublished);
        $this->entry('pages_ru', 'ru-contacts', 'contacts', 'Контакты');

        Collection::findByHandle('pages')->structure()->in('default')->tree([
            ['entry' => 'home'],
            ['entry' => 'contacts'],
            ['entry' => 'ru'],
        ])->save();

        Entry::find('ru')->set('translation', 'home')->save();
        Entry::find('contacts')->set('translation', 'ru-contacts')->save();

        Entry::make()->id('review-uk')->collection('reviews')->data(['content' => self::UK_REVIEW, 'language' => 'uk'])->save();
        Entry::make()->id('review-ru')->collection('reviews')->data(['content' => self::RU_REVIEW, 'language' => 'ru'])->save();

        $uk = GlobalSet::make('site_settings')->title('Site settings');
        $uk->save();
        $uk->inDefaultSite()->data(['address' => 'м. Харків', 'phone' => '+380000000000'])->save();

        $ru = GlobalSet::make('site_settings_ru')->title('Site settings ru');
        $ru->save();
        $ru->inDefaultSite()->data(['address' => 'г. Харьков', 'phone' => ''])->save();

        Nav::make('main')->title('Main')->save();
        Nav::make('main_ru')->title('Main ru')->save();
    }

    /**
     * A case entry, saved quietly, so no listener runs; link pairs with link().
     */
    protected function makeCase(string $collection, string $slug, bool $published = true): EntryContract
    {
        $entry = Entry::make()
            ->collection($collection)
            ->slug('test-'.$slug)
            ->published($published)
            ->data(['title' => 'Case '.$slug]);

        $entry->saveQuietly();

        return $entry;
    }

    /**
     * Link two entries the way an editor does: set the field on one and save it.
     */
    /**
     * A third language `be` under `/be`, with the twin collection `cases_be`.
     */
    protected function addBelarusian(): void
    {
        Collection::make('cases_be')->routes('be/cases/{slug}')->template('page')->save();
        $this->changeSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
            'collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'cases', 'language' => 'be']],
        ]);
    }

    /**
     * A uk case with its ru and be twins, stored as a translation group and saved
     * quietly: the uk case lists both twins, each twin links the uk case.
     *
     * @return array{0: EntryContract, 1: EntryContract, 2: EntryContract}
     */
    protected function makeGroup(bool $bePublished = true): array
    {
        $uk = $this->makeCase('cases', 'uk');
        $ru = $this->makeCase('cases_ru', 'ru');
        $be = $this->makeCase('cases_be', 'be', $bePublished);

        $uk->set('translation', [$ru->id(), $be->id()])->saveQuietly();
        $ru->set('translation', $uk->id())->saveQuietly();
        $be->set('translation', $uk->id())->saveQuietly();

        return [$uk, $ru, $be];
    }

    protected function link(EntryContract $entry, EntryContract $partner): void
    {
        $entry->set('translation', $partner->id())->save();
    }

    protected function fresh(EntryContract $entry): EntryContract
    {
        return Entry::find($entry->id());
    }

    private function entry(string $collection, string $id, string $slug, string $title, bool $published = true): void
    {
        Entry::make()->id($id)->collection($collection)->slug($slug)->published($published)->data(['title' => $title])->save();
    }
}
