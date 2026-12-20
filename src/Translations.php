<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Data\AlternateData;
use Isapp\LanguageRegistry\Data\LanguageData;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Structures\Page;

/**
 * The language of an entry and the link to its translation.
 *
 * Every routable collection holds one language, so the language of an entry comes from
 * its collection. One exception: the entry at the home URI of a language (for example
 * `/ru` in the default `pages` collection) has that language. Tagged collections carry
 * a `language` field instead.
 *
 * The ServiceProvider binds it scoped(): it keeps the home entries of the request.
 *
 * @see docs/specs/language-registry.md
 */
class Translations
{
    /** @var Collection<string, Entry|null> */
    private Collection $homes;

    public function __construct(private readonly Languages $languages, private readonly Handles $handles)
    {
        $this->homes = collect();
    }

    /**
     * The language of an entry, or null when it has none (a shared or unknown
     * collection).
     *
     * - Routable collection: the collection's language. The `pages` entry at a
     *   language's home URI (`/ru`) has that language.
     * - Tagged collection: its `language` field; no value means the default.
     */
    public function of(mixed $entry): ?string
    {
        $entry = $this->entry($entry);

        if ($entry === null) {
            return null;
        }

        $handle = (string) $entry->collectionHandle();
        $language = $this->handles->collectionLanguage($handle);

        if ($language !== null) {
            return $this->languageAt($entry, $language);
        }

        return $this->handles->isTagged($handle) ? $this->taggedLanguageOf($entry) : null;
    }

    /**
     * The IDs the entry's `translation` field stores. A default-language entry lists one
     * entry per other language; an entry of another language links its default-language
     * entry. A string and a list both count.
     *
     * @return list<string>
     */
    public function translationIds(mixed $entry): array
    {
        return collect($this->entry($entry)?->get('translation'))
            ->filter(fn (mixed $id): bool => is_string($id) && $id !== '')
            ->values()
            ->all();
    }

    /**
     * The first ID the entry's `translation` field stores, or null.
     */
    public function translationId(mixed $entry): ?string
    {
        return $this->translationIds($entry)[0] ?? null;
    }

    /**
     * The translation group of an entry, keyed by language, in any status: the entry
     * itself, its default-language entry and the entries that one lists. One entry per
     * language: the entry itself wins, then the default-language entry, then the list
     * order. An entry without a language is left out.
     *
     * @return Collection<string, Entry>
     */
    public function group(mixed $entry): Collection
    {
        $entry = $this->entry($entry);
        $own = $entry === null ? null : $this->of($entry);

        if ($own === null) {
            return collect();
        }

        $anchor = $this->languages->isDefault($own) ? $entry : $this->linked($entry)->first();
        $members = collect([$entry]);

        if ($anchor !== null) {
            $members = $members->push($anchor)->merge($this->languages->isDefault($this->of($anchor) ?? '') ? $this->linked($anchor) : []);
        }

        return $members
            ->map(fn (Entry $member): array => [$this->of($member), $member])
            ->filter(fn (array $member): bool => $member[0] !== null)
            ->unique(fn (array $member): string => (string) $member[0])
            ->mapWithKeys(fn (array $member): array => [$member[0] => $member[1]]);
    }

    /**
     * The live member of the entry's group in a language, other than the entry itself.
     * For a member in any status, ask group().
     */
    public function translationIn(mixed $entry, string $language): ?Entry
    {
        $member = $this->group($entry)->get($language);

        return $member !== null && $member->id() !== $this->entry($entry)?->id() && $this->isLive($member) ? $member : null;
    }

    /**
     * The live translation in the first other language that has one.
     *
     * @deprecated 1.1.0 With three or more languages, ask translationIn() per language.
     */
    public function translationOf(mixed $entry): ?Entry
    {
        $own = $this->of($entry);

        return $own === null ? null : collect($this->languages->others($own))
            ->map(fn (string $language): ?Entry => $this->translationIn($entry, $language))
            ->filter()
            ->first();
    }

    /**
     * Hreflang alternates for an entry: every live member of its group, and `x-default`
     * (the default-language member). Empty when the entry is not live (a draft or
     * preview), when no other member is live, or when the default-language member is not
     * live: a lone self-reference adds nothing.
     *
     * @return Collection<int, AlternateData>
     */
    public function alternates(mixed $entry): Collection
    {
        $entry = $this->entry($entry);

        if ($entry === null || ! $this->isLive($entry)) {
            return collect();
        }

        $urls = $this->group($entry)
            ->filter(fn (Entry $member): bool => $this->isLive($member))
            ->map(fn (Entry $member): mixed => $member->absoluteUrl())
            ->filter(fn (mixed $url): bool => is_string($url) && $url !== '');
        $default = $this->languages->default();

        $alternates = $this->languages->settings()->languages
            ->filter(fn (LanguageData $language): bool => $urls->has($language->code))
            ->map(fn (LanguageData $language): AlternateData => new AlternateData(hreflang: $language->hreflang, url: $urls->get($language->code)))
            ->values();

        if ($alternates->count() < 2 || ! $urls->has($default)) {
            return collect();
        }

        return $alternates->push(new AlternateData(hreflang: 'x-default', url: $urls->get($default)));
    }

    /**
     * Where the language switcher of a page goes: the published translation of the
     * entry, else the home of the other language. Null while that home is not live:
     * the switcher is hidden then. "The other" is the first of others().
     *
     * @deprecated 1.1.0 With three or more languages, use the `language_switcher` tag.
     */
    public function switchUrl(mixed $entry = null): ?string
    {
        $pair = $entry === null ? null : $this->translationOf($entry);

        if ($pair !== null) {
            return $pair->url();
        }

        $other = $this->languages->others()[0] ?? null;

        return $other !== null && $this->hasLiveHome($other) ? $this->languages->homeUri($other) : null;
    }

    /**
     * The home entry of a language, published or not. Found by URI and memoised
     * for the request.
     */
    public function home(?string $language = null): ?Entry
    {
        $language ??= $this->languages->current();

        if (! $this->homes->has($language)) {
            $home = Entries::findByUri($this->languages->homeUri($language));
            $this->homes->put($language, $home instanceof Entry ? $home : null);
        }

        return $this->homes->get($language);
    }

    /**
     * True when the home page of the language is published, so it may be linked.
     */
    public function hasLiveHome(?string $language = null): bool
    {
        $home = $this->home($language);

        return $home !== null && $this->isLive($home);
    }

    /**
     * Published, and dated in the past for a dated collection: what the front end
     * shows. Statamic's own status() answers both. A redirect is not live: its URL is
     * the URL of its target, so hreflang and the switcher would point to another page.
     */
    public function isLive(Entry $entry): bool
    {
        return $entry->status() === 'published' && ! $entry->isRedirect() && $entry->url() !== null;
    }

    /**
     * The entries the `translation` field of the entry stores, without missing ones.
     *
     * @return Collection<int, Entry>
     */
    private function linked(Entry $entry): Collection
    {
        return collect($this->translationIds($entry))
            ->map(fn (string $id): mixed => Entries::find($id))
            ->filter(fn (mixed $linked): bool => $linked instanceof Entry)
            ->values();
    }

    /**
     * The entry behind a value, or null for anything that is not an entry. Statamic's
     * cascade gives `$page` as a Structures\Page for `pages`, not as the Entry.
     */
    private function entry(mixed $entry): ?Entry
    {
        $entry = $entry instanceof Page ? $entry->entry() : $entry;

        return $entry instanceof Entry ? $entry : null;
    }

    /**
     * The `language` field of an entry of a tagged collection; no value or an unknown
     * value means the default language.
     */
    private function taggedLanguageOf(Entry $entry): string
    {
        $value = $entry->get('language');

        return is_string($value) && $this->languages->isKnown($value) ? $value : $this->languages->default();
    }

    /**
     * The language of a routable entry, in a collection of the given language.
     *
     * - In a collection of the default language, the URL decides, as SetLanguage does
     *   for the request: `/ru` and `/ru/team` are ru, `/rux` is the default. So the
     *   `/ru` entry of `pages` is the ru home, and a page an editor puts under it is ru.
     * - In a collection of another language, only another language's home URI changes
     *   the language. Otherwise the entry keeps the language of its collection.
     */
    private function languageAt(Entry $entry, string $collectionLanguage): string
    {
        $uri = $entry->uri();
        $default = $this->languages->default();

        if ($uri !== null && $collectionLanguage === $default) {
            return $this->languages->fromPath($uri);
        }

        return $this->languages->settings()->languages
            ->first(fn (LanguageData $language): bool => $language->code !== $default && $language->homeUri() === $uri)
            ?->code ?? $collectionLanguage;
    }
}
