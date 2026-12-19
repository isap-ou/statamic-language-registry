<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Http\Request;
use Isapp\LanguageRegistry\Facades\Handles as HandlesFacade;
use Isapp\LanguageRegistry\Facades\Language;
use Isapp\LanguageRegistry\Facades\Translation;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use Isapp\LanguageRegistry\Translations;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

/**
 * The registry answers the language questions from the config:
 * docs/specs/language-registry.md, FR-1.
 */
class LanguagesTest extends TestCase
{
    use BuildsLanguageContent;

    public function test_handles_map_between_the_languages(): void
    {
        $handles = app(Handles::class);

        $this->assertSame('cases_ru', $handles->collection('cases', 'ru'));
        $this->assertSame('cases', $handles->collection('cases_ru', 'uk'));
        $this->assertSame('main_ru', $handles->navigation('main', 'ru'));
        $this->assertSame('site_settings_ru', $handles->globalSet('site_settings', 'ru'));
        $this->assertSame('cases', $handles->baseCollection('cases_ru'));
        $this->assertNull($handles->collectionLanguage('reviews'));
        $this->assertSame('unknown', $handles->collection('unknown', 'ru'));
    }

    public function test_paths_get_the_language_prefix(): void
    {
        $languages = app(Languages::class);

        $this->assertSame('/cases', $languages->url('/cases', 'uk'));
        $this->assertSame('/ru/cases', $languages->url('/cases', 'ru'));
        $this->assertSame('/ru', $languages->url('/', 'ru'));
        $this->assertSame('/', $languages->url('/', 'uk'));
    }

    public function test_a_path_gives_its_language(): void
    {
        $languages = app(Languages::class);

        $this->assertSame('uk', $languages->fromPath('/'));
        $this->assertSame('ru', $languages->fromPath('/ru'));
        $this->assertSame('ru', $languages->fromPath('ru/contacts'));
        $this->assertSame('uk', $languages->fromPath('/rux'));
    }

    public function test_an_entry_gets_the_language_of_its_collection_or_its_home_uri(): void
    {
        $this->buildSite();
        $translations = app(Translations::class);

        $this->assertSame('uk', $translations->of(Entry::find('home')));
        $this->assertSame('uk', $translations->of(Entry::find('contacts')));
        $this->assertSame('ru', $translations->of(Entry::find('ru')));
        $this->assertSame('ru', $translations->of(Entry::find('ru-contacts')));
        $this->assertSame('ru', $translations->of(Entry::find('review-ru')));
        $this->assertSame('uk', $translations->of(Entry::make()->collection('reviews')));
        $this->assertNull($translations->of('not an entry'));
    }

    /**
     * An editor can drag a page of a default-language collection under the home of
     * another language. Its URL then starts with that language's prefix, and the
     * request runs in that language (SetLanguage reads the path). The entry must have
     * the same language, or one page sends ru UI text with uk hreflang and og:locale.
     */
    public function test_an_entry_under_another_languages_home_gets_that_language(): void
    {
        $this->buildSite();
        $this->entry('pages', 'ru-team', 'team', 'Команда');
        $this->entry('pages', 'rux', 'rux', 'Rux');
        Collection::findByHandle('pages')->structure()->in('default')->tree([
            ['entry' => 'home'],
            ['entry' => 'contacts'],
            ['entry' => 'rux'],
            ['entry' => 'ru', 'children' => [['entry' => 'ru-team']]],
        ])->save();
        $translations = app(Translations::class);

        $this->assertSame('/ru/team', Entry::find('ru-team')->uri());
        $this->assertSame('ru', $translations->of(Entry::find('ru-team')));
        $this->assertSame('uk', $translations->of(Entry::find('rux')), 'A prefix lookalike is not the prefix.');
        $this->assertSame('uk', $translations->of(Entry::find('contacts')));
    }

    public function test_a_shared_or_unregistered_entry_has_no_language(): void
    {
        $this->buildSite();
        $this->changeSettings(['shared_collections' => ['team']]);
        Collection::make('team')->save();
        Collection::make('news')->save();
        $handles = app(Handles::class);
        $translations = app(Translations::class);

        $this->assertTrue($handles->isShared('team'));
        $this->assertNull($translations->of(Entry::make()->collection('team')));
        $this->assertNull($translations->of(Entry::make()->collection('news')));
    }

    public function test_a_link_in_the_same_language_is_no_translation(): void
    {
        $this->buildSite();
        $first = $this->makeCase('cases', 'first');
        $second = $this->makeCase('cases', 'second');
        $first->set('translation', $second->id())->saveQuietly();

        $this->assertNull(app(Translations::class)->translationOf($this->fresh($first)));
    }

    public function test_the_language_state_starts_from_the_request_path(): void
    {
        $this->app->instance('request', Request::create('/ru/contacts'));
        $this->app->forgetScopedInstances();

        $this->assertSame('ru', app(Languages::class)->current());
    }

    public function test_a_language_key_may_differ_from_its_locale_and_hreflang(): void
    {
        $languages = static::settings()['languages'];
        $languages[1] = [...$languages[1], 'locale' => 'ru_UA', 'hreflang' => 'ru-UA'];
        $this->changeSettings(['languages' => $languages]);
        $languages = app(Languages::class);

        $this->assertSame('ru_UA', $languages->language('ru')?->locale);
        $this->assertSame('ru-UA', $languages->language('ru')?->hreflang);
        $this->assertSame('ru', $languages->fromPath('/ru/contacts'));
    }

    public function test_an_unknown_language_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(Languages::class)->setCurrent('de');
    }

    public function test_the_facade_reads_the_scoped_registry_of_the_request(): void
    {
        app(Languages::class)->setCurrent('ru');

        $this->assertSame('ru', Language::current());
        $this->assertSame('ru_RU', Language::language()?->og);
        $this->assertSame(['uk'], Language::others());
        $this->assertSame('cases_ru', HandlesFacade::collection('cases'));
        $this->assertNull(Translation::switchUrl());
    }

    public function test_the_home_url_comes_from_the_prefix(): void
    {
        $languages = app(Languages::class);

        $this->assertSame('http://localhost', $languages->homeUrl('uk'));
        $this->assertSame('http://localhost/ru', $languages->homeUrl('ru'));
    }
}
