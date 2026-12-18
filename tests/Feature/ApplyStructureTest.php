<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Actions\ApplyStructure;
use Isapp\LanguageRegistry\Enums\TreeKind;
use Isapp\LanguageRegistry\Support\StructureMirror;
use Isapp\LanguageRegistry\Support\StructureSync;
use Isapp\LanguageRegistry\Support\TwinRoutes;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Nav;
use Statamic\Facades\User;

/**
 * The tree of the default language gives its order to the twins: docs/specs/language-registry.md, FR-17.
 */
class ApplyStructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Collection::make('docs')->routes('{parent_uri}/{slug}')->structureContents(['root' => true])->save();
        Collection::make('docs_ru')->routes((new TwinRoutes)->prefixed('{parent_uri}/{slug}', 'ru'))->structureContents(['root' => true])->save();
        Nav::make('menu')->title('Menu')->save();
        Nav::make('menu_ru')->title('Menu ru')->save();
        $this->changeSettings([
            'collection_pairs' => [['base' => 'docs', 'language' => 'ru']],
            'navigation_pairs' => [['base' => 'menu', 'language' => 'ru']],
        ]);

        foreach (['home', 'about', 'team', 'untranslated'] as $slug) {
            Entry::make()->id($slug)->collection('docs')->slug($slug)->data(['title' => $slug])->save();
        }

        foreach (['home', 'about', 'team', 'only-ru'] as $slug) {
            $data = $slug === 'only-ru' ? ['title' => $slug] : ['title' => $slug, 'translation' => $slug];
            Entry::make()->id('ru-'.$slug)->collection('docs_ru')->slug($slug)->data($data)->save();
        }

        Collection::findByHandle('docs_ru')->structure()->in('default')->tree([
            ['entry' => 'ru-home'],
            ['entry' => 'ru-only-ru'],
            ['entry' => 'ru-team'],
            ['entry' => 'ru-about'],
        ])->save();
        Collection::findByHandle('docs')->structure()->in('default')->tree([
            ['entry' => 'home'],
            ['entry' => 'untranslated', 'children' => [['entry' => 'about', 'children' => [['entry' => 'team']]]]],
        ])->save();
    }

    public function test_the_action_gives_the_base_order_to_the_twin_collection(): void
    {
        $this->app->make(StructureSync::class)->apply(Collection::findByHandle('docs'));

        $this->assertSame([
            ['entry' => 'ru-home'],
            ['entry' => 'ru-about', 'children' => [['entry' => 'ru-team']]],
            ['entry' => 'ru-only-ru'],
        ], Collection::findByHandle('docs_ru')->structure()->in('default')->tree());
        $this->assertSame('/ru/about/team', Entry::find('ru-team')->uri());
    }

    public function test_the_action_shows_only_for_a_base_with_twins(): void
    {
        $action = $this->app->make(ApplyStructure::class);

        $this->assertTrue($action->visibleTo(Collection::findByHandle('docs')));
        $this->assertFalse($action->visibleTo(Collection::findByHandle('docs_ru')));
        $this->assertTrue($action->visibleTo(Nav::findByHandle('menu')));
        $this->assertFalse($action->visibleTo(Nav::findByHandle('menu_ru')));
    }

    public function test_the_action_needs_the_right_to_change_every_twin_tree(): void
    {
        $action = $this->app->make(ApplyStructure::class);
        $admin = User::make()->email('admin@example.com')->makeSuper()->save();
        $editor = User::make()->email('editor@example.com')->save();

        $this->assertTrue($action->authorize($admin, Collection::findByHandle('docs')));
        $this->assertTrue($action->authorize($admin, Nav::findByHandle('menu')));
        $this->assertFalse($action->authorize($editor, Collection::findByHandle('docs')));
        $this->assertFalse($action->authorize($editor, Nav::findByHandle('menu')));
    }

    public function test_a_base_without_a_structure_gives_no_right_and_changes_nothing(): void
    {
        Collection::make('notes')->save();
        Collection::make('notes_ru')->save();
        $this->changeSettings(['collection_pairs' => [['base' => 'docs', 'language' => 'ru'], ['base' => 'notes', 'language' => 'ru']]]);
        $notes = Collection::findByHandle('notes');

        $this->assertFalse($this->app->make(ApplyStructure::class)->authorize(User::make()->email('admin@example.com')->makeSuper()->save(), $notes));

        $this->app->make(StructureSync::class)->apply($notes);
        $this->assertFalse(Collection::findByHandle('notes_ru')->hasStructure());
    }

    public function test_a_navigation_keeps_its_own_nodes_and_its_url_nodes(): void
    {
        Nav::findByHandle('menu_ru')->makeTree('default', [
            ['id' => 'r-url', 'url' => '/ru/blog', 'title' => 'Блог'],
            ['id' => 'r-team', 'entry' => 'ru-team', 'title' => 'Команда'],
            ['id' => 'r-about', 'entry' => 'ru-about'],
        ])->save();
        Nav::findByHandle('menu')->makeTree('default', [
            ['id' => 'b-about', 'entry' => 'about', 'children' => [['id' => 'b-team', 'entry' => 'team']]],
            ['id' => 'b-url', 'url' => '/blog'],
        ])->save();

        $this->app->make(StructureSync::class)->apply(Nav::findByHandle('menu'));

        $this->assertSame([
            ['id' => 'r-about', 'entry' => 'ru-about', 'children' => [['id' => 'r-team', 'entry' => 'ru-team', 'title' => 'Команда']]],
            ['id' => 'r-url', 'url' => '/ru/blog', 'title' => 'Блог'],
        ], Nav::findByHandle('menu_ru')->in('default')->tree());
    }

    public function test_a_navigation_keeps_an_entry_that_the_base_shows_twice(): void
    {
        Nav::findByHandle('menu_ru')->makeTree('default', [
            ['id' => 'r-about', 'entry' => 'ru-about'],
            ['id' => 'r-team', 'entry' => 'ru-team'],
        ])->save();
        Nav::findByHandle('menu')->makeTree('default', [
            ['id' => 'b-about', 'entry' => 'about'],
            ['id' => 'b-team', 'entry' => 'team'],
            ['id' => 'b-about-again', 'entry' => 'about'],
        ])->save();

        $this->app->make(StructureSync::class)->apply(Nav::findByHandle('menu'));

        $tree = Nav::findByHandle('menu_ru')->in('default')->tree();
        $this->assertSame(['ru-about', 'ru-team', 'ru-about'], array_column($tree, 'entry'));
        $this->assertSame(['r-about', 'r-team'], array_slice(array_column($tree, 'id'), 0, 2));
        $this->assertNotSame('r-about', $tree[2]['id']);
    }

    public function test_the_toggle_mirrors_on_each_save_of_a_base_tree(): void
    {
        $this->changeSettings(['mirror_structure' => true]);

        Collection::findByHandle('docs')->structure()->in('default')->tree([
            ['entry' => 'home'],
            ['entry' => 'team'],
            ['entry' => 'about'],
        ])->save();

        $this->assertSame(['ru-home', 'ru-team', 'ru-about', 'ru-only-ru'], array_column(Collection::findByHandle('docs_ru')->structure()->in('default')->tree(), 'entry'));
    }

    public function test_the_toggle_mirrors_on_each_save_of_a_base_navigation(): void
    {
        $this->changeSettings(['mirror_structure' => true]);
        Nav::findByHandle('menu_ru')->makeTree('default', [
            ['id' => 'r-about', 'entry' => 'ru-about'],
            ['id' => 'r-team', 'entry' => 'ru-team'],
        ])->save();

        Nav::findByHandle('menu')->makeTree('default', [
            ['id' => 'b-team', 'entry' => 'team'],
            ['id' => 'b-about', 'entry' => 'about'],
        ])->save();

        $this->assertSame(['r-team', 'r-about'], array_column(Nav::findByHandle('menu_ru')->in('default')->tree(), 'id'));
    }

    public function test_the_twin_root_stays_first_when_it_has_no_base_page(): void
    {
        Collection::findByHandle('docs_ru')->structure()->in('default')->tree([
            ['entry' => 'ru-only-ru'],
            ['entry' => 'ru-home'],
            ['entry' => 'ru-about'],
            ['entry' => 'ru-team'],
        ])->save();

        $this->app->make(StructureSync::class)->apply(Collection::findByHandle('docs'));

        $this->assertSame([
            ['entry' => 'ru-only-ru'],
            ['entry' => 'ru-home'],
            ['entry' => 'ru-about', 'children' => [['entry' => 'ru-team']]],
        ], Collection::findByHandle('docs_ru')->structure()->in('default')->tree());
    }

    public function test_the_twin_root_never_keeps_children(): void
    {
        Entry::find('ru-home')->delete();
        Collection::findByHandle('docs_ru')->structure()->in('default')->tree([
            ['entry' => 'ru-about'],
            ['entry' => 'ru-team'],
            ['entry' => 'ru-only-ru'],
        ])->save();

        $this->app->make(StructureSync::class)->apply(Collection::findByHandle('docs'));

        $this->assertSame([
            ['entry' => 'ru-about'],
            ['entry' => 'ru-team'],
            ['entry' => 'ru-only-ru'],
        ], Collection::findByHandle('docs_ru')->structure()->in('default')->tree());
    }

    public function test_only_entries_of_the_twin_collection_take_part(): void
    {
        $mirror = $this->app->make(StructureMirror::class);
        $base = [['entry' => 'home'], ['entry' => 'about']];

        $this->assertSame([['entry' => 'ru-home'], ['entry' => 'ru-about']], $mirror->mirror($base, [], 'ru', TreeKind::Collection, null, 'docs_ru'));
        $this->assertSame([], $mirror->mirror($base, [], 'ru', TreeKind::Collection, null, 'pages_ru'));
    }

    public function test_without_the_toggle_a_save_changes_no_twin(): void
    {
        Collection::findByHandle('docs')->structure()->in('default')->tree([['entry' => 'home'], ['entry' => 'team']])->save();

        $this->assertSame(['ru-home', 'ru-only-ru', 'ru-team', 'ru-about'], array_column(Collection::findByHandle('docs_ru')->structure()->in('default')->tree(), 'entry'));
    }
}
