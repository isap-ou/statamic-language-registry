<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\File;
use Isapp\LanguageRegistry\Registry;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Addon;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;

/**
 * Saving the settings creates the missing twins: docs/specs/language-registry.md, FR-12.
 */
class WizardTest extends TestCase
{
    use BuildsLanguageContent;

    private string $blueprints;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // The wizard writes blueprint files: give it a copy of the fixtures.
        $this->blueprints = sys_get_temp_dir().'/language-registry-blueprints-'.getmypid();
        File::deleteDirectory($this->blueprints);
        File::copyDirectory(__DIR__.'/../__fixtures__/blueprints', $this->blueprints);
        $app['config']->set('statamic.system.blueprints_path', $this->blueprints);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->blueprints);

        parent::tearDown();
    }

    public function test_a_new_language_gets_a_twin_collection_with_its_home_at_the_root(): void
    {
        $this->buildSite();

        $this->saveSettings([
            'languages' => [...static::settings()['languages'], ['key' => 'be', 'name' => 'Беларуская', 'prefix' => 'be']],
            'collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'pages', 'language' => 'be']],
        ]);

        $twin = Collection::findByHandle('pages_be');
        $this->assertNotNull($twin);
        $this->assertSame("{{ parent_uri ?: 'be' }}/{{ slug }}", $twin->route('default'));
        $this->assertSame('page', $twin->template());
        $this->assertTrue($twin->structure()->expectsRoot());

        $blueprint = Blueprint::find('collections.pages_be.page');
        $this->assertNotNull($blueprint);
        $this->assertFalse($blueprint->hasField('translation'));
        $this->assertSame(['pages'], $twin->entryBlueprint()->field('translation')->get('collections'));

        Entry::make()->id('be-home')->collection('pages_be')->slug('home')->data(['title' => 'Галоўная'])->save();
        $twin->structure()->in('default')->tree([['entry' => 'be-home']])->save();
        $this->assertSame('/be', Entry::find('be-home')->uri());
    }

    public function test_a_twin_navigation_gets_the_base_tree_in_the_other_language(): void
    {
        $this->buildSite();
        Entry::make()->id('untranslated')->collection('pages')->slug('untranslated')->data(['title' => 'Без перекладу'])->save();
        Nav::findByHandle('main')->collections(['pages'])->maxDepth(3)->save();
        Nav::findByHandle('main')->makeTree('default', [
            ['id' => 'n1', 'entry' => 'home'],
            ['id' => 'n2', 'entry' => 'untranslated', 'children' => [['id' => 'n3', 'entry' => 'contacts']]],
            ['id' => 'n4', 'url' => 'https://example.com', 'title' => 'Example'],
        ])->save();

        $this->saveSettings(['navigation_pairs' => [['base' => 'main', 'language' => 'ru', 'twin' => 'main_copy']]]);

        $twin = Nav::findByHandle('main_copy');
        $this->assertSame(['pages_ru'], $twin->collections()->map->handle()->all());
        $this->assertSame(3, $twin->maxDepth());

        $tree = $twin->in('default')->tree();
        $this->assertSame(['ru', 'ru-contacts', null], array_map(fn (array $node): ?string => $node['entry'] ?? null, $tree));
        $this->assertSame('https://example.com', $tree[2]['url']);
        $this->assertNotSame('n4', $tree[2]['id']);
    }

    public function test_a_twin_global_set_gets_the_blueprint_and_no_values(): void
    {
        $this->buildSite();

        $this->saveSettings(['global_pairs' => [['base' => 'site_settings', 'language' => 'ru', 'twin' => 'site_settings_copy']]]);

        $twin = GlobalSet::findByHandle('site_settings_copy');
        $this->assertNotNull($twin?->inDefaultSite());
        $this->assertSame([], $twin->inDefaultSite()->data()->all());
        $this->assertNotNull(Blueprint::find('globals.site_settings_copy'));
    }

    public function test_a_mounted_twin_hangs_under_the_twin_of_the_mount_page(): void
    {
        $this->buildSite();
        Collection::make('blog')->routes('{mount}/{slug}')->mount('contacts')->save();

        $this->saveSettings(['collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'blog', 'language' => 'ru']]]);

        $twin = Collection::findByHandle('blog_ru');
        $this->assertSame('ru-contacts', $twin->mount()?->id());
        Entry::make()->id('ru-article')->collection('blog_ru')->slug('article')->data(['title' => 'Статья'])->save();
        $this->assertSame('/ru/contacts/article', Entry::find('ru-article')->uri());
    }

    public function test_a_mounted_twin_without_a_twin_mount_page_keeps_the_mount_path(): void
    {
        $this->buildSite();
        Entry::make()->id('news')->collection('pages')->slug('news')->data(['title' => 'Новини'])->save();
        Collection::findByHandle('pages')->structure()->in('default')->tree([['entry' => 'home'], ['entry' => 'contacts'], ['entry' => 'ru'], ['entry' => 'news']])->save();
        Collection::make('blog')->routes('{mount}/{slug}')->mount('news')->save();

        $this->saveSettings(['collection_pairs' => [...static::settings()['collection_pairs'], ['base' => 'blog', 'language' => 'ru']]]);

        $twin = Collection::findByHandle('blog_ru');
        $this->assertNull($twin->mount());
        Entry::make()->id('ru-article')->collection('blog_ru')->slug('article')->data(['title' => 'Статья'])->save();
        $this->assertSame('/ru/news/article', Entry::find('ru-article')->uri());
    }

    public function test_an_existing_twin_stays_as_it_is(): void
    {
        $this->buildSite();
        $blueprint = File::get($this->blueprints.'/collections/pages_ru/page.yaml');

        $this->saveSettings([]);

        $this->assertSame('ru/{slug}', Collection::findByHandle('pages_ru')->route('default'));
        $this->assertSame('г. Харьков', GlobalSet::findByHandle('site_settings_ru')->inDefaultSite()->get('address'));
        $this->assertSame($blueprint, File::get($this->blueprints.'/collections/pages_ru/page.yaml'));
    }

    public function test_a_blueprint_that_a_deleted_twin_left_stays_as_it_is(): void
    {
        $this->buildSite();
        $blueprint = File::get($this->blueprints.'/collections/pages_ru/page.yaml');
        Collection::findByHandle('pages_ru')->delete();

        $this->saveSettings([]);

        $this->assertNotNull(Collection::findByHandle('pages_ru'));
        $this->assertSame($blueprint, File::get($this->blueprints.'/collections/pages_ru/page.yaml'));
    }

    /**
     * Saves the settings the way the settings page does: through the addon, with events.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveSettings(array $changes): void
    {
        Addon::get($this->addonId())->settings()->set([...static::settings(), ...$changes])->save();
    }
}
