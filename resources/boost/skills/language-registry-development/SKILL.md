---
name: language-registry-development
description: "Use when working in a Statamic 6 project that uses isapp/statamic-language-registry: several languages on one Statamic site, each with its own collections and a URL prefix. Trigger when the request mentions the language registry, its settings page or resources/addons/language-registry.yaml, the Languages, Handles or Translations classes or the Language, Handles or Translation facades, GlobalsLocalizer, LanguageFilter, LocalizedGlobals, ImageAlt or the ImageAlt facade, alt_{language} asset fields, SetLanguage, the translation field or the language-registry::translation fieldset, SyncTranslationLink, TranslationInOtherLanguage, the language_switcher tag, the Create translation or Apply structure actions, SitemapEntries or AssertsLanguageRegistry. Also trigger for these tasks: add a language, a paired or tagged collection, a navigation or a global set per language; link an entry to its translation; build hreflang tags or a language switcher; translate a form or a validation message; write the alt text of an image; show reviews or other entries per language; set up the sitemap alternates; test the content against the registry."
---

# Statamic Language Registry Development

## When to use this skill

`isapp/statamic-language-registry` runs several languages on one Statamic site. The site has one entry in `resources/sites.yaml`. Each language has its own collections, navigations and global sets. A URL prefix tells the languages apart: the default language at `/`, another one under `/ru`.

Use this skill when you do one of these:

- Change the settings of the registry (in the CP or in `resources/addons/language-registry.yaml`).
- Add a paired collection, a tagged collection, a navigation or a global set.
- Link entries as translations, or build hreflang tags or a language switcher.
- Show the entries of a tagged collection (for example reviews) per language.
- Read global text in the current language.
- Write the `alt` of an image in the current language.
- Change a form, so that its validation messages come in the visitor's language.
- Set up the sitemap of `pecotamic/sitemap`.
- Test the content of the site with `AssertsLanguageRegistry`.

## The main rule

The registry is the one source of the language facts. Three services answer the questions. Inject them in PHP, or use their facades in Blade:

- `Isapp\LanguageRegistry\Languages` (facade `Facades\Language`): the languages, the current language, prefixes and home URLs.
- `Isapp\LanguageRegistry\Handles` (facade `Facades\Handles`): the collection, navigation or global set of each language.
- `Isapp\LanguageRegistry\Translations` (facade `Facades\Translation`): the language of an entry, its translation, the alternates and the switcher URL.

Never hard-code a prefix (`/ru`), a handle suffix (`_ru`) or a language key (`'ru'`). Never compare `request()->path()` with a prefix yourself.

The values in this example are for a request under `/ru`:

```php
use Isapp\LanguageRegistry\Facades\Handles;
use Isapp\LanguageRegistry\Facades\Language;
use Isapp\LanguageRegistry\Facades\Translation;

Language::current();                 // 'ru'
Language::url('/contacts');          // '/ru/contacts'
Language::homeUrl();                 // the absolute URL of the ru home
Language::language()->hreflang;      // the `hreflang` value of ru
Handles::collection('articles');     // 'articles_ru'
Handles::navigation('main');         // 'main_ru'
Translation::of($entry);             // the language of an entry, or null (an entry of the default collection under /ru is ru)
Translation::translationIn($entry, 'ru'); // the live page of the group in ru, or null
Translation::group($entry);          // every page of the group, keyed by language
```

## Install

```bash
composer require isapp/statamic-language-registry
```

## The registry

The registry is the addon settings. An editor changes them on the CP page **Tools → Addons → Language Registry → Settings**. Statamic stores them in `resources/addons/language-registry.yaml`. There is no config file. A developer can write the YAML file, for example in a seeder or for a new site:

```yaml
languages:
  - { key: uk, name: Українська, label: UA, prefix: '', locale: uk, hreflang: uk, og: uk_UA }
  - { key: ru, name: Русский, label: RU, prefix: ru, locale: ru, hreflang: ru, og: ru_RU }
collection_pairs:
  - { base: pages, language: ru, twin: pages_ru }
  - { base: articles, language: ru }        # twin: articles_ru
navigation_pairs:
  - { base: main, language: ru }
global_pairs:
  - { base: site_settings, language: ru }
tagged_collections: [reviews]
shared_collections: []
share_globals:
  - { variable: settings, global: site_settings }
```

- The first language is the default language. It has no prefix. Every other language needs a unique prefix.
- A pair is keyed by the handle of the default language. An empty twin means `{base}_{language}`.
- The addon caches the settings (`language-registry.settings` in the default cache store). A changed YAML file is read again by itself. With a database driver, or in a test that writes the settings without the settings page, call `app(\Isapp\LanguageRegistry\Registry::class)->forget()` after the write.
- `locale` is the Laravel locale. `hreflang` goes into the hreflang tags and `<html lang>`. `og` goes into `og:locale`.
- The home of another language is the root of its structured twin (`/ru`), or an entry of the default `pages` collection at `/ru`. The prefix gives it its language.
- A shared collection belongs to no language. Its entries show in every language.
- Other keys: `inject_head`, `inject_form_language`, `asset_alt`, `mirror_structure`, `statamic_web`, `web` (toggles), `sitemap_changefreq`, `sitemap_priority`, `sitemap_priorities` (rows of `collection`, `priority`).
- Read any value from `Languages::settings()`, a `Data\SettingsData` object (for example `settings()->mirrorStructure`). `Handles::collectionPairs()`, `navigationPairs()` and `globalPairs()` give the pairs: base handle → language → handle.

## Add a language or a paired collection

1. Add the language row, or the pair row, and save the settings. The save does the rest:
   - It creates a missing twin collection with the settings and the blueprints of its base, and the route of the base under the prefix. A route with `{parent_uri}` becomes `{{ parent_uri ?: 'ru' }}/{{ slug }}`, so the prefix comes once.
   - It creates a missing navigation with the tree of its base, and a missing global set with the blueprint of its base and no values. Fill only the fields that differ: the rest falls back to the base.
   - It never changes or deletes what exists.
2. Do not add the `translation` field or the `language` field to a blueprint. `EnsureLanguageFields` adds them at runtime. A field that the blueprint file has stays as it is.
3. Keep the blueprints of both collections with the same fields. `assertTwinBlueprintsHaveTheSameFields()` checks it.

## Link translations

- In the CP, the action "Create translation" copies an entry as a draft into the twin collection and links both entries. Its `entries` fields point to the translations of the linked entries; an entry without a translation is left out. The action stays while the group lacks a language. The filter "Translation" → "No translation" lists the entries whose group lacks a language.
- A CP save of a link needs the right to edit every entry whose link changes (the twins, an old page that loses its link). "Create translation" needs the right to edit the entry and to create entries in the twin collection. Code without a current user is not checked.
- The translations of a page form a group. The default-language page lists one page per other language; each other page links the default-language page. With two languages the field holds one ID.
- Set the `translation` field on one entry and save it. The listener `SyncTranslationLink` writes the back links and frees the old pages. A save of a twin with the default-language page adds the twin to that page's list and frees the old page of its language.
- Do not write the back link yourself. Do not set the field on both sides in a migration or a seeder: save one side with `save()`, not `saveQuietly()`, so the listener runs.
- The rule `TranslationInOtherLanguage` blocks the entry itself, an entry in the same language, two entries of one language on a default-language page, and on another page any target outside the default language.
- Use `translationIn()` and `group()`. `translationOf()` and `switchUrl()` are deprecated: they see only the first other language.
- On a new entry the rule knows only its collection. In the default `pages` collection, save the home of the other language once before you link it, or set the link on the default home.
- A link shows (hreflang, switcher) only when both entries are live: published, and dated in the past in a dated collection.
- The action "Apply structure to other languages" gives the twin trees the order of the base tree. With `mirror_structure` on, each save of a base tree does it.

## Views

The addon adds to each page, unless the page has it already: `lang` on `<html>`, the hreflang alternates and `og:locale` in `<head>`, and a hidden `language` input in each form that posts to `/!/forms/…`. Do not add them to a template again. Turn a part off with `inject_head` or `inject_form_language`.

The switcher:

```antlers
{{ language_switcher }}

{{ language_switcher }}
    {{ if current }}<span>{{ label }}</span>{{ elseif url }}<a href="{{ url }}">{{ label }}</a>{{ /if }}
{{ /language_switcher }}
```

- The single tag renders `language-registry::switcher`. Override it in `resources/views/vendor/language-registry/switcher.blade.php`.
- Each row has `code`, `name`, `label`, `hreflang`, `current`, `default` and `url`. The url is the page for the current language, else its live translation, else the live home of that language, else null.
- In Blade: `<s:language_switcher />`, or `\Isapp\LanguageRegistry\Facades\Translation::alternates($entry)` (items with `->hreflang` and `->url`) and `\Isapp\LanguageRegistry\Facades\Translation::translationIn($entry, $code)`. The package registers no alias, so a Blade view names the full class.

## Tagged collections

A tagged collection has one entry per language and a `language` field (a select with the language keys). No value means the default language.

```php
use Isapp\LanguageRegistry\LanguageFilter;

public function __construct(private readonly LanguageFilter $filter) {}

$reviews = $this->filter->filter($entries);          // the current language
$reviews = $this->filter->filter($entries, 'ru');
```

Inject `LanguageFilter` through the constructor. There is no static call and no facade for it.

An editor's entries picker lists every language, so a page can hold an entry of another language. `values()` removes those ids from a set of field values before they augment: `entries` fields, also inside `grid`, `group`, `replicator` and `bard` rows, and in fieldtypes that extend them. A removed single id becomes `[]`, so the field default does not come back. The addon's own `translation` field stays. It writes one `debug` log line per removed entry.

```php
use Statamic\Fields\Values;

$values = $this->filter->values($values);           // Values in, Values out
```

## Global text

The global set of another language holds only the fields that differ. An empty field falls back to the default set.

```php
use Isapp\LanguageRegistry\GlobalsLocalizer;

public function __construct(private readonly GlobalsLocalizer $globals) {}

$this->globals->for('site_settings')->get('address');        // the current language
$this->globals->for('site_settings', 'ru')->get('address');
$this->globals->for('site_settings')->value('contact_link')?->url();   // augmented: a link field gives an ArrayableLink
$this->globals->for('site_settings')->withoutFallback()->get('logo_link'); // the own set only
```

`get()` gives the stored value. `value()` gives the augmented value, with one `Value` layer taken off: a `link` field gives an `ArrayableLink` (it casts to the URL of `entry::<id>`), an `assets` field gives assets. When the own value augments to nothing (a link to a deleted entry), `value()` takes the fallback set. When no set stores a value, `value()` gives the `default` of the field in the blueprint. Read a `link` field with `value()`, or the page prints `entry::<id>`.

The `share_globals` rows give every view a variable with the global set in the current language, for example `$settings`.

## Image alt text

One asset serves every language. While the setting `asset_alt` is on (Site tab, section Images, on by default), every asset blueprint with an `alt` field gets `alt_{language}` for each other language, for example `alt_ru`. The `alt` field is for the default language. Do not add these fields to a blueprint file by hand. A save in the blueprint editor of the CP writes them into the file; from then on the toggle does not remove them.

Never print `alt=""` and never read `alt` of an asset directly. Read the alt of the current language with `ImageAlt` and give the text of the page as the fallback:

```php
use Isapp\LanguageRegistry\ImageAlt;

public function __construct(private readonly ImageAlt $imageAlt) {}

$this->imageAlt->for($entry->hero_image, $entry->title);   // an asset, a Value, an assets query or collection
$this->imageAlt->for('images::lawyer/avatar.jpg', __('site.lawyer_avatar_alt'));   // an asset id or URL
```

```blade
<img src="{{ $image->url() }}" alt="{{ \Isapp\LanguageRegistry\Facades\ImageAlt::for($image, $title) }}">
```

An empty alt in the current language gives the trimmed fallback, never the alt of another language. `ImageAlt::field('ru')` gives the handle of the field (`alt_ru`). Pass an asset, a `Value`, an id (`images::lawyer/avatar.jpg`) or a URL. A raw stored path (`$entry->get('hero_image')` gives `hero.jpg`) is not an id: it gives the fallback. Use the augmented value or add the container (`images::hero.jpg`). An image in Bard gets the `alt` of the default language from Statamic.

## Forms

A Statamic form posts to `/!/forms/{form}`, outside the language prefix. The addon adds a hidden `language` input to each such form on the page. A form in a nocache region does not get it. Put it into that template:

```blade
<input type="hidden" name="language" value="{{ \Isapp\LanguageRegistry\Facades\Language::current() }}">
```

`SetLanguage` takes a known posted `language` on a request other than GET or HEAD. An unknown value is ignored.

## Middleware and static cache

- `SetLanguage` runs in `statamic.web` right after Statamic's `Localize`, before the static cache. It also runs on Statamic's nocache route and takes the language from the posted page URL. `SetLanguageInWebGroup` is pushed to the end of `web` when the addon boots; middleware that another package pushes later runs after it.
- Turn a group off with the `statamic_web` or `web` toggle. Do not set the locale in your own middleware.
- The listener invalidates the other pages of the group in the static cache when an entry changes or goes live by its date.
- The listener flushes the whole static cache when the home of a language goes live, stops being live or is deleted.
- A save of the settings page flushes the whole static cache.

## Sitemap (pecotamic/sitemap)

In `config/pecotamic/sitemap.php`:

```php
'properties' => [\Isapp\LanguageRegistry\Sitemap\SitemapEntries::class, 'properties'],
'entry_types' => [/* the routable collections of the registry */],
'include_terms' => false,
'include_collection_terms' => false,
```

- Set the priorities in the settings: `sitemap_changefreq`, `sitemap_priority` and the `sitemap_priorities` rows per default-language collection.
- The alternates skip a redirect and an entry that `exclude_urls` or `filter` leaves out.
- The addon renders the view `pecotamic/sitemap::sitemap` with the `xhtml:link` alternates. A view of the application in `resources/views/vendor/pecotamic/sitemap` wins.

## Testing

```php
use Isapp\LanguageRegistry\Testing\AssertsLanguageRegistry;

class LanguageRegistryTest extends TestCase
{
    use AssertsLanguageRegistry;

    public function test_the_content_matches_the_language_registry(): void
    {
        $this->assertLanguageRegistry();
    }
}
```

`assertLanguageRegistry()` runs all the checks. Each check is also a method of its own:

- `assertRegistryHandlesExist()`
- `assertEveryCollectionIsInTheRegistry()`
- `assertTaggedCollectionsHaveALanguageField()`
- `assertTwinBlueprintsHaveTheSameFields()`
- `assertPairedBlueprintsHaveATranslationField()`
- `assertTranslationLinksAreReciprocal()`

`Languages`, `Handles` and `Translations` read the settings (`Data\SettingsData`) when the container makes them. In a test, forget the scoped instances first, then bind the registry you need:

```php
use Isapp\LanguageRegistry\Data\SettingsData;
use Isapp\LanguageRegistry\Registry;

$this->app->forgetScopedInstances();
$this->app->instance(SettingsData::class, $this->app->make(Registry::class)->fromSettings([
    'languages' => [['key' => 'uk', 'prefix' => ''], ['key' => 'ru', 'prefix' => 'ru']],
    'collection_pairs' => [['base' => 'pages', 'language' => 'ru']],
]));
```

## Limits

- A link joins an entry of the default language and one twin. Two non-default languages do not link each other.
- The site must run at the root of its domain.
- The field handles `translation` and `language` are fixed.
- An image in Bard gets the `alt` of the default language: Statamic reads `alt` directly.
- A save in the blueprint editor writes the ensured fields into the blueprint file. Another addon that rewrites a blueprint later can drop them.
