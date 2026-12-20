# Language Registry for Statamic

A Statamic 6 addon for a site with its languages on one Statamic site. Each language has its own collections and a URL prefix (`/` for the default language, `/ru` for Russian, and so on).

An editor sets up and runs the languages in the Control Panel. A developer installs the package and needs no template edits.

The addon gives:

- a settings page in the CP: the languages and the pairs of collections, navigations and global sets;
- a wizard: a save of the settings creates the missing twin collections, navigations and global sets;
- the `translation` field and the `language` field in the blueprints, without a blueprint edit;
- the action "Create translation": a copy of an entry as a draft in the other language, linked both ways;
- the filter "Translation" in the entry listing: entries without a translation, or with a draft one;
- the action "Apply structure to other languages", and an optional automatic mirror of the page tree;
- `<html lang>`, hreflang alternates, `og:locale` and the form language, added to each page;
- the tag `{{ language_switcher }}`;
- the language of each request, from its path or from a posted `language` field;
- global sets per language with a per-field fallback to the default language;
- an alt field per language on the assets, and `ImageAlt` to read the alt of the current language;
- optional: hreflang alternates in the sitemap of `pecotamic/sitemap`;
- a testing trait that checks the content of a site against the registry.

## Install

```bash
composer require isapp/statamic-language-registry
```

## Set up in the Control Panel

Open **Tools → Addons → Language Registry → Settings**. The page needs the permission `edit isapp/statamic-language-registry settings` (a super user has it). Statamic stores the settings in `resources/addons/language-registry.yaml`.

1. **Languages.** The first row is the default language. It lives at `/` and has no prefix. Every other row needs a unique prefix, for example `ru` for `/ru`. Save.
2. **Pairs.** The tab has a section for collections, for navigations and for global sets. Add a row per collection, navigation and global set of the default language, and pick the other language. Leave the twin handle empty for `{base}_{language}` (`pages_ru`), or type the handle of a twin that exists. Save.
3. The save creates each twin that does not exist yet:
   - a collection with the settings and the blueprints of its base, and its route under the prefix. A structured base gives a structured twin. When the base has a root page, the root of the twin is the home of the language (`/ru`).
   - a navigation with the collections, the depth and the tree of its base, in the other language;
   - an empty global set with the blueprint of its base. It falls back to the base field by field, so fill only the fields that differ.
   The wizard never changes or deletes what exists.
4. **Collections.** The section **Structure** has the toggle for the automatic structure mirror. In **Collections without twins**, list the collections with one entry per language (for example reviews): their entries get a `language` field. List the shared collections: one entry serves every language.
5. **Site.** The sections **Page markup** (the page markup and the form language), **Images** (an alt field per language), **Global sets in every view**, **Sitemap** and **Middleware**.

## Work with translations

- **Create translation.** In the entry listing or on an entry, run the action "Create translation". The copy is a draft in the twin collection, with the same data and slug. Both entries link each other. An `entries` field of the copy points to the translations of the linked entries; an entry without a translation is left out, and an entry of a collection that is not paired stays. The copy of the home becomes the root of the twin tree; a child goes under the twin of its parent. With more than one other language, pick the language. The action stays while the page lacks a language, and offers only the missing languages; a bulk run skips an entry that already has the chosen language. The action needs the right to edit the entry and to create entries in the twin collection.
- **Translation filter.** Filter the listing by "No translation" (a page that lacks a language), select all and run "Create translation" once.
- **Link by hand.** Pick the twin in the `translation` field of one entry and save. The addon writes the link back to the other entry. With three or more languages, see [Three or more languages](#three-or-more-languages). A copy made by "Duplicate" gets no link. The editor needs the right to edit every entry whose link changes: the twin, and an old partner that loses its link.
- **Apply structure.** In the list of collections or navigations, run "Apply structure to other languages" on the default-language one. Each twin tree takes the order of the base tree. A page without a translation is skipped and its children move up. Pages that only the other language has stay at the end. With the toggle "Apply the structure automatically", each save of a base tree does the same.

Hreflang and the switcher show a translation only while both entries are published.

### Three or more languages

The translations of a page form a group. The page of the default language holds the group: its `translation` field lists one page per other language. Each other page links the page of the default language. Set the link on either side:

- On the uk page, pick the ru page and the be page. Both get the link back.
- On the be page, pick the uk page. The uk page adds the be page to its list; a be page that it listed before loses its link.

Hreflang, the switcher and the sitemap show every published page of the group. A redirect entry is no translation: it has the URL of its target. A page of another language cannot link a page that is not in the default language. With two languages, nothing changes: the field holds one page, and the stored value stays one ID.

## Front end

The addon adds to each Statamic page, unless the page has it already:

- `lang` on `<html>`, the hreflang alternates and `og:locale` in `<head>`;
- a hidden `language` input in each form that posts to `/!/forms/…`, so the validation messages come in the language of the page. A form in a nocache region does not get it.

Add the switcher to a layout:

```antlers
{{ language_switcher }}
```

The single tag renders `resources/views/vendor/language-registry/switcher.blade.php` when the site has that file, else the view of the package. The pair form loops over all languages:

```antlers
{{ language_switcher }}
    {{ if current }}<span>{{ label }}</span>{{ elseif url }}<a href="{{ url }}">{{ label }}</a>{{ /if }}
{{ /language_switcher }}
```

Each row has `code`, `name`, `label`, `hreflang`, `current`, `default` and `url`. The url is the page for the current language, else its published translation, else the published home of that language, else empty. Pass `id="…"` for another entry. In Blade, use `<s:language_switcher />`.

Helpers for Blade and PHP come in three services, each with a facade in `Isapp\LanguageRegistry\Facades`. A fourth service, `ImageAlt`, gives the alt text of an image (see [Image alt text](#image-alt-text)):
- `Languages` (facade `Language`): the languages and the current one. `Language::current()`, `Language::url('/contacts')`, `Language::homeUrl()`, `Language::language()->hreflang` (the `Data\LanguageData` of the current language).
- `Handles` (facade `Handles`): the collections, navigations and global sets of each language. `Handles::collection('articles')` (the handle in the current language), `Handles::navigation('main')`, `Handles::globalSet('site_settings')`.
- `Translations` (facade `Translation`): the language of an entry and its translation. `Translation::of($entry)`, `Translation::translationIn($entry, 'ru')` (the live page of the group in that language), `Translation::group($entry)` (every page of the group, keyed by language), `Translation::alternates($entry)` (a collection of `Data\AlternateData` with `hreflang` and `url`). `translationOf()` and `switchUrl()` are deprecated since 1.1.0: they see only the first other language.

In PHP, inject the service through the constructor. Inject `Isapp\LanguageRegistry\LanguageFilter` and call `filter($entries)` to keep the entries of the current language, or `values($values)` to remove the entry ids of another language from Statamic field values (also inside grid, group, replicator and bard rows). It keeps the `translation` field. Inject `Isapp\LanguageRegistry\GlobalsLocalizer` and call `for('site_settings')->get('address')` to read a global value with the fallback. `value('key')` gives the augmented value (a `link` field gives an `ArrayableLink`: it casts to the URL), and takes the fallback set when the own value augments to nothing. When no set stores a value, `value('key')` gives the `default` of the field in the blueprint. `withoutFallback()` reads only the set of the language.

## Image alt text

One asset serves every language, so each language needs its own alt text. The toggle **Add an alt field per language to assets** (Site tab, section Images) is on by default. While it is on, every asset blueprint with an `alt` field gets `alt_{language}` for each other language, for example `alt_ru`. The `alt` field is for the default language. A blueprint without `alt` (for example a container of documents) stays as it is.

Read the alt of the current language with `ImageAlt` (facade `Isapp\LanguageRegistry\Facades\ImageAlt`). Give the text of the page as the fallback:

```blade
<img src="{{ $image->url() }}" alt="{{ \Isapp\LanguageRegistry\Facades\ImageAlt::for($image, $title) }}">
```

`for($source, $fallback = '', $language = null)` takes an asset, a Statamic `Value`, an assets query or collection (the first asset counts), an asset id (`images::hero.jpg`) or URL, or null. An empty alt in the language, or an asset that is not found, gives the trimmed fallback. It never gives the alt of another language. `field('ru')` gives the handle of the field (`alt_ru`).

A raw stored path (`$entry->get('hero_image')` gives `hero.jpg`) is not an id, so it gives the fallback. Use the augmented value of the field, or add the container: `images::hero.jpg`.

The static cache does not refresh a page when an editor changes an alt. Statamic treats its own `alt` field the same way. Add the asset container to the invalidation rules of `config/statamic/static_caching.php`, or clear the cache.

## Middleware

The addon puts `SetLanguage` into `statamic.web` right after Statamic's `Localize` middleware, before the static cache. It also adds `SetLanguage` to Statamic's nocache route, which takes the language from the path of the page. `SetLanguageInWebGroup` is pushed to the end of `web` when the addon boots; middleware that another package pushes later runs after it. Turn a group off on the **Site** tab of the settings. The middleware stays in its group and reads its toggle on each request, so a change applies from the next request.

A Statamic form posts to `/!/forms/{form}`, outside the language prefix. The posted `language` field gives the language of that request. The addon adds the field (see [Front end](#front-end)). A form in a nocache region needs it in its template:

```blade
<input type="hidden" name="language" value="{{ \Isapp\LanguageRegistry\Facades\Language::current() }}">
```

## Static cache

The addon caches its settings in the default cache store (`language-registry.settings`): Statamic resolves Antlers in every value each time it loads addon settings, which costs about 30 ms. A save of the settings page forgets the cache. A changed `resources/addons/language-registry.yaml` (for example after a deploy) is read again by itself. With a database driver for addon settings, a change outside the settings page needs `app(\Isapp\LanguageRegistry\Registry::class)->forget()`.

A save of the settings page flushes the whole static cache: the settings change the markup of every page.

Every page without a published translation links the home of the other language in its switcher. So the listener flushes the whole static cache when the home of a language goes live, stops being live or is deleted. When an entry changes or goes live by its date, the listener invalidates the other pages of its group in the static cache.

## Sitemap (pecotamic/sitemap)

With `pecotamic/sitemap` installed, `/sitemap.xml` lists the hreflang alternates of each published pair. Set the priorities on the **Site** tab of the settings, and point the sitemap at them in `config/pecotamic/sitemap.php`:

```php
'properties' => [\Isapp\LanguageRegistry\Sitemap\SitemapEntries::class, 'properties'],
'entry_types' => [/* the routable collections of the registry */],
'include_terms' => false,
'include_collection_terms' => false,
```

The pecotamic defaults list every collection and every taxonomy term. Set `entry_types` and the two term keys for your site.

The alternates come only from the collections in `entry_types` (all routable collections when it is `null`), and a redirect gives none: a redirect has the URL of its target. An entry that the sitemap leaves out (`exclude_urls`, `filter`) is no alternate either.

A view of your own in `<view path>/vendor/pecotamic/sitemap` (for example `resources/views/vendor/pecotamic/sitemap`) still wins. It gets `$alternates` too: a collection keyed by the absolute URL, with `hreflang` and `url` in each item.

## Limits

- A link joins an entry of the default language and one twin. With three or more languages, an entry of the default language links one of them; the switcher sends the other languages to their home.
- The site must run at the root of its domain. The switcher links the home URI (`/ru`) without a base path.
- On a new entry the validation rule knows only its collection. In the default `pages` collection, save the home of the other language once before you link it, or set the link on the default home.
- The `translation` and `language` fields and the `alt_{language}` fields of the assets come at runtime. A save in the blueprint editor writes them into the blueprint file; then the field of the file wins, and the toggle `asset_alt` does not remove an alt field from the file. Another addon that rewrites the blueprint after this addon can drop them.
- A twin collection of a nested structure gets an Antlers route, for example `{{ parent_uri ?: 'ru' }}/{{ slug }}`: the prefix comes once, for a page without a parent.
- An image in Bard gets the `alt` of the default language: Statamic reads `alt` directly.
- The wizard and the actions work on the default Statamic site. The addon targets one Statamic site (Statamic Core).

## Laravel Boost

The package ships a Boost guideline (`resources/boost/guidelines/core.blade.php`) and the skill `language-registry-development`. Run `php artisan boost:install` or `php artisan boost:update` in your site to add them.

## Testing your site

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

## Development

```bash
composer install
npm install
composer check        # Pint, PHPMD, deptrac and PHPUnit
composer format       # Pint writes the PHP style
npm run format        # Prettier writes the Blade views
```

The code follows these rules:
- No static methods, static properties or constants of our own. The exceptions are what Statamic or a package requires: `title()`, `$handle`, `getFacadeAccessor()` and `SitemapEntries::properties()` (pecotamic calls the config value as a function).
- Services come through the constructor. Four places take services from the container: `Rules\TranslationInOtherLanguage` (Statamic builds the rule with `new`), `Listeners\CreateLanguageTwins` (it makes the services again after a settings save), `Sitemap\SitemapEntries::properties()` (pecotamic calls it as a function) and `Testing\AssertsLanguageRegistry` (a trait of the test case).
- Structured values pass as `spatie/laravel-data` objects (`src/Data`). Closed sets of values are enums (`src/Enums`).
- Collections replace the `array_*` functions.
- `deptrac.yaml` sets the layers: Enums, Data, Core, Rules, Integration, Facades, Testing and Provider.
- `phpmd.yml` sets the PHPMD rules. `phpmd.baseline.xml` holds the size findings for `SettingsData`, `CreateLanguageTwins` and `ServiceProvider`. PDepend 3 keeps a cache in `$XDG_CACHE_HOME/pdepend`, else in `~/.cache/pdepend`. If PHPMD shows an old result, clear that folder.

## License

MIT. See [LICENSE.md](LICENSE.md).
