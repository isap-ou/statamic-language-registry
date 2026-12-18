<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\File;
use Isapp\LanguageRegistry\Actions\CreateTranslation;
use Isapp\LanguageRegistry\Support\TwinRoutes;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\Concerns\MakesEditors;
use Isapp\LanguageRegistry\Tests\TestCase;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;

/**
 * "Create translation" copies an entry into the other language: docs/specs/language-registry.md, FR-13.
 */
class CreateTranslationActionTest extends TestCase
{
    use BuildsLanguageContent;
    use MakesEditors;

    private string $blueprints;

    /**
     * A test writes blueprint files: give it a copy of the fixtures.
     */
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $this->blueprints = sys_get_temp_dir().'/language-registry-action-blueprints-'.getmypid();
        File::deleteDirectory($this->blueprints);
        File::copyDirectory(__DIR__.'/../__fixtures__/blueprints', $this->blueprints);
        $app['config']->set('statamic.system.blueprints_path', $this->blueprints);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->blueprints);

        parent::tearDown();
    }

    public function test_it_shows_only_for_an_unlinked_entry_of_a_paired_collection(): void
    {
        $this->buildSite();
        $case = $this->makeCase('cases', 'one');

        $action = $this->app->make(CreateTranslation::class);

        $this->assertTrue($action->visibleTo($case));
        $this->assertFalse($action->visibleTo(Entry::find('contacts')));
        $this->assertFalse($action->visibleTo(Entry::find('review-uk')));
    }

    public function test_it_copies_a_draft_and_links_both_ways(): void
    {
        $this->buildSite();
        $case = $this->makeCase('cases', 'one');

        $copy = $this->translate($case);

        $this->assertSame('cases_ru', $copy->collectionHandle());
        $this->assertFalse($copy->published());
        $this->assertSame('test-one', $copy->slug());
        $this->assertSame('Case one', $copy->get('title'));
        $this->assertSame($case->id(), $copy->get('translation'));
        $this->assertSame($copy->id(), Entry::find($case->id())->get('translation'));
        $this->assertFalse($this->app->make(CreateTranslation::class)->visibleTo(Entry::find($case->id())));
    }

    public function test_a_twin_entry_is_copied_into_the_default_language(): void
    {
        $this->buildSite();
        $case = $this->makeCase('cases_ru', 'two');

        $this->assertSame('cases', $this->translate($case)->collectionHandle());
    }

    public function test_the_copy_of_the_home_becomes_the_root_and_a_child_goes_under_the_twin_parent(): void
    {
        $this->makeDocs();

        $home = $this->translate(Entry::find('d-home'));
        $about = $this->translate(Entry::find('d-about'));
        $team = $this->translate(Entry::find('d-team'));

        $this->assertSame('/ru', Entry::find($home->id())->uri());
        $this->assertSame('/ru/about', Entry::find($about->id())->uri());
        $this->assertSame('/ru/about/team', Entry::find($team->id())->uri());
    }

    public function test_the_copy_of_the_home_becomes_the_root_when_other_pages_were_translated_first(): void
    {
        $this->makeDocs();

        $about = $this->translate(Entry::find('d-about'));
        $team = $this->translate(Entry::find('d-team'));
        $home = $this->translate(Entry::find('d-home'));

        $this->assertSame($home->id(), Collection::findByHandle('docs_ru')->structure()->in('default')->tree()[0]['entry']);
        $this->assertSame('/ru', Entry::find($home->id())->uri());
        $this->assertSame('/ru/about', Entry::find($about->id())->uri());
        // The about copy was the root when team was copied; the root has no children.
        $this->assertSame('/ru/team', Entry::find($team->id())->uri());
    }

    public function test_the_copy_keeps_blueprint_and_date_and_leaves_out_fields_that_are_not_duplicated(): void
    {
        $this->buildSite();
        $story = ['tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'note', 'field' => ['type' => 'text', 'duplicate' => false]],
        ]]]]]];
        Blueprint::make('story')->setNamespace('collections.cases')->setContents($story)->save();
        Blueprint::make('story')->setNamespace('collections.cases_ru')->setContents($story)->save();
        Collection::findByHandle('cases')->dated(true)->save();
        Collection::findByHandle('cases_ru')->dated(true)->save();
        $entry = Entry::make()->collection('cases')->blueprint('story')->slug('dated')->date('2026-01-15')
            ->data(['title' => 'Dated', 'note' => 'only here']);
        $entry->saveQuietly();

        $copy = $this->translate($entry);

        $this->assertSame('story', $copy->blueprint()->handle());
        $this->assertSame('2026-01-15', $copy->date()->format('Y-m-d'));
        $this->assertSame('Dated', $copy->get('title'));
        $this->assertNull($copy->get('note'));
    }

    public function test_the_copy_points_its_entries_fields_to_the_translations(): void
    {
        $this->buildSite();
        Entry::make()->id('about')->collection('pages')->slug('about')->data(['title' => 'Про нас'])->save();
        $page = ['type' => 'entries', 'collections' => ['pages', 'pages_ru']];
        $cards = ['main' => ['sets' => ['card' => ['fields' => [['handle' => 'page', 'field' => [...$page, 'max_items' => 1]]]]]]];
        $story = ['tabs' => ['main' => ['sections' => [['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'page', 'field' => [...$page, 'max_items' => 1]],
            ['handle' => 'untranslated', 'field' => [...$page, 'max_items' => 1]],
            ['handle' => 'pages', 'field' => $page],
            ['handle' => 'reviews', 'field' => ['type' => 'entries', 'collections' => ['reviews']]],
            ['handle' => 'rows', 'field' => ['type' => 'grid', 'fields' => [['handle' => 'page', 'field' => $page]]]],
            ['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => $cards]],
            ['handle' => 'body', 'field' => ['type' => 'bard', 'sets' => $cards]],
        ]]]]]];
        Blueprint::make('story')->setNamespace('collections.cases')->setContents($story)->save();
        Blueprint::make('story')->setNamespace('collections.cases_ru')->setContents($story)->save();
        $entry = Entry::make()->collection('cases')->blueprint('story')->slug('linked')->data([
            'title' => 'Linked',
            'page' => 'contacts',
            'untranslated' => 'about',
            'pages' => ['contacts', 'about', 'ru-contacts'],
            'reviews' => ['review-uk'],
            'rows' => [['id' => 'r1', 'page' => ['contacts', 'about']]],
            'blocks' => [['id' => 'b1', 'type' => 'card', 'enabled' => true, 'page' => 'contacts']],
            'body' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Text']]],
                ['type' => 'set', 'attrs' => ['id' => 's1', 'values' => ['type' => 'card', 'page' => 'contacts']]],
            ],
        ]);
        $entry->saveQuietly();

        $copy = $this->translate($entry);

        // A page with a translation becomes the translation; a page without one is left out.
        $this->assertSame('ru-contacts', $copy->get('page'));
        $this->assertNull($copy->get('untranslated'));
        $this->assertSame(['ru-contacts'], $copy->get('pages'));
        // An entry outside the paired collections stays.
        $this->assertSame(['review-uk'], $copy->get('reviews'));
        $this->assertSame(['ru-contacts'], $copy->get('rows')[0]['page']);
        $this->assertSame('ru-contacts', $copy->get('blocks')[0]['page']);
        $this->assertSame('card', $copy->get('blocks')[0]['type']);
        $this->assertSame('ru-contacts', $copy->get('body')[1]['attrs']['values']['page']);
        $this->assertSame('Text', $copy->get('body')[0]['content'][0]['text']);
    }

    public function test_a_taken_slug_gets_a_number(): void
    {
        $this->buildSite();
        $this->makeCase('cases_ru', 'one');

        $this->assertSame('test-one-2', $this->translate($this->makeCase('cases', 'one'))->slug());
    }

    public function test_with_two_other_languages_the_editor_picks_one(): void
    {
        $this->buildSite();
        Collection::make('cases_be')->routes('be/cases/{slug}')->save();
        $this->changeSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
            'collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'cases', 'language' => 'be']],
        ]);
        $case = $this->makeCase('cases', 'three');

        $action = $this->app->make(CreateTranslation::class)->items(collect([$case]));
        $this->assertSame(['ru' => 'Русский', 'be' => 'Беларуская'], $action->fields()->all()['language']->get('options'));

        $action->run(collect([$case]), ['language' => 'be']);

        $this->assertSame('cases_be', Entry::find(Entry::find($case->id())->get('translation'))->collectionHandle());
    }

    public function test_after_the_first_copy_the_action_offers_the_missing_language_only(): void
    {
        $this->buildSite();
        $this->addBelarusian();
        $case = $this->makeCase('cases', 'group');

        $this->app->make(CreateTranslation::class)->items(collect([$case]))->run(collect([$case]), ['language' => 'ru']);
        $case = Entry::find($case->id());
        $action = $this->app->make(CreateTranslation::class)->items(collect([$case]));

        $this->assertTrue($action->visibleTo($case));
        $this->assertCount(0, $action->fields()->all());
        $action->run(collect([$case]), []);

        $group = $this->app->make(Translations::class)->group(Entry::find($case->id()));
        $this->assertSame(['uk', 'ru', 'be'], $group->keys()->all());
        $this->assertFalse($this->app->make(CreateTranslation::class)->visibleTo(Entry::find($case->id())));
    }

    public function test_a_bulk_run_skips_an_entry_that_has_the_chosen_language(): void
    {
        $this->buildSite();
        $this->addBelarusian();
        $linked = $this->makeCase('cases', 'linked');
        $ru = $this->makeCase('cases_ru', 'linked');
        $this->link($linked, $ru);
        $alone = $this->makeCase('cases', 'alone');
        $items = collect([$linked, $alone]);
        $action = $this->app->make(CreateTranslation::class)->items($items);

        $this->assertSame(['ru' => 'Русский', 'be' => 'Беларуская'], $action->fields()->all()['language']->get('options'));
        $action->run($items, ['language' => 'ru']);

        $this->assertSame($ru->id(), Entry::find($linked->id())->get('translation'));
        $this->assertSame('cases_ru', Entry::find(Entry::find($alone->id())->get('translation'))->collectionHandle());
    }

    public function test_one_entry_redirects_to_the_copy(): void
    {
        $this->buildSite();
        $case = $this->makeCase('cases', 'four');
        $action = $this->app->make(CreateTranslation::class);

        $action->run(collect([$case]), []);

        $this->assertSame(Entry::find(Entry::find($case->id())->get('translation'))->editUrl(), $action->redirect(collect([$case]), []));
    }

    public function test_a_bulk_run_copies_each_entry_and_does_not_redirect(): void
    {
        $this->buildSite();
        $cases = collect([$this->makeCase('cases', 'b1'), $this->makeCase('cases', 'b2')]);
        $action = $this->app->make(CreateTranslation::class)->items($cases);

        $action->run($cases, []);

        $this->assertCount(2, Entry::query()->where('collection', 'cases_ru')->get());
        $this->assertFalse($action->redirect($cases, []));
    }

    public function test_the_action_needs_edit_rights_on_the_source_and_create_rights_in_the_twin(): void
    {
        $this->buildSite();
        $case = $this->makeCase('cases', 'five');
        $action = $this->app->make(CreateTranslation::class);

        $this->assertTrue($action->authorize($this->editor(['edit cases entries', 'create cases_ru entries']), $case));
        $this->assertFalse($action->authorize($this->editor(['view cases entries', 'create cases_ru entries']), $case));
        $this->assertFalse($action->authorize($this->editor(['create cases_ru entries']), $case));
        $this->assertFalse($action->authorize($this->editor(['edit cases entries', 'create cases entries']), $case));
    }

    public function test_run_refuses_a_chosen_language_the_user_may_not_create_in(): void
    {
        $this->withTwoOtherLanguages();
        $case = $this->makeCase('cases', 'six');
        $this->actingAs($this->editor(['edit cases entries', 'create cases_ru entries']));
        $action = $this->app->make(CreateTranslation::class)->items(collect([$case]));

        $this->assertTrue($action->authorize(User::current(), $case));

        try {
            $action->run(collect([$case]), ['language' => 'be']);
            $this->fail('The action created an entry in a collection the user may not create in.');
        } catch (AuthorizationException) {
            $this->assertNull(Entry::find($case->id())->get('translation'));
            $this->assertCount(0, Entry::query()->where('collection', 'cases_be')->get());
        }
    }

    public function test_a_language_without_a_twin_collection_is_not_offered(): void
    {
        $this->buildSite();
        $this->changeSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
        ]);
        $case = $this->makeCase('cases', 'seven');
        $action = $this->app->make(CreateTranslation::class)->items(collect([$case]));

        $this->assertCount(0, $action->fields()->all());

        $action->run(collect([$case]), []);

        $this->assertSame('cases_ru', Entry::find(Entry::find($case->id())->get('translation'))->collectionHandle());
    }

    /**
     * A structured `docs` collection and its twin: home (the root), about, about/team.
     */
    private function makeDocs(): void
    {
        Collection::make('docs')->routes('{parent_uri}/{slug}')->structureContents(['root' => true])->save();
        Collection::make('docs_ru')->routes((new TwinRoutes)->prefixed('{parent_uri}/{slug}', 'ru'))->structureContents(['root' => true])->save();
        $this->changeSettings(['collection_pairs' => [['base' => 'docs', 'language' => 'ru']]]);

        foreach (['d-home' => 'home', 'd-about' => 'about', 'd-team' => 'team'] as $id => $slug) {
            Entry::make()->id($id)->collection('docs')->slug($slug)->data(['title' => ucfirst($slug)])->saveQuietly();
        }
        Collection::findByHandle('docs')->structure()->in('default')->tree([
            ['entry' => 'd-home'],
            ['entry' => 'd-about', 'children' => [['entry' => 'd-team']]],
        ])->save();
    }

    private function withTwoOtherLanguages(): void
    {
        $this->buildSite();
        Collection::make('cases_be')->routes('be/cases/{slug}')->save();
        $this->changeSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
            'collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'cases', 'language' => 'be']],
        ]);
    }

    private function translate(EntryContract $entry): EntryContract
    {
        $this->app->make(CreateTranslation::class)->items(collect([$entry]))->run(collect([$entry]), []);

        return Entry::find(Entry::find($entry->id())->get('translation'));
    }
}
