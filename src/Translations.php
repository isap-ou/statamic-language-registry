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
            return $this->homeLanguageOf($entry) ?? $language;
        }

        return $this->handles->isTagged($handle) ? $this->taggedLanguageOf($entry) : null;
    }

    /**
     * The ID the entry's `translation` field stores, or null.
     */
    public function translationId(mixed $entry): ?string
    {
        $value = collect($this->entry($entry)?->get('translation'))->first();

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The linked entry in the other language, but only when it is published, has a
     * URL, and really is in another language. Anything else gives null, so no caller
     * can link to a draft or to a same-language page.
     */
    public function translationOf(mixed $entry): ?Entry
    {
        $id = $this->translationId($entry);
        $target = $id === null ? null : Entries::find($id);

        if (! $target instanceof Entry || ! $this->isLive($target)) {
            return null;
        }

        $own = $this->of($entry);
        $theirs = $this->of($target);

        return $own !== null && $theirs !== null && $own !== $theirs ? $target : null;
    }

    /**
     * Hreflang alternates for an entry: itself, its published translation, and
     * `x-default` (the default-language member of the pair). Empty when the entry is
     * not live (a draft or preview) or has no published translation: a lone
     * self-reference adds nothing.
     *
     * @return Collection<int, AlternateData>
     */
    public function alternates(mixed $entry): Collection
    {
        $entry = $this->entry($entry);
        $pair = $this->translationOf($entry);
        $own = $this->of($entry);

        if ($entry === null || $pair === null || $own === null || ! $this->isLive($entry)) {
            return collect();
        }

        $default = $this->languages->default();
        $urls = collect([$own => $entry->absoluteUrl(), $this->of($pair) => $pair->absoluteUrl()])
            ->filter(fn (mixed $url): bool => is_string($url) && $url !== '');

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
     * the switcher is hidden then. The registry assumes two languages: "the other" is the first of others().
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
     * shows. Statamic's own status() answers both.
     */
    public function isLive(Entry $entry): bool
    {
        return $entry->status() === 'published' && $entry->url() !== null;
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
     * The language other than the default whose home URI the entry holds, or null.
     * This lets an entry of a default-language collection be another language's home
     * (for example the `/ru` entry of `pages`).
     */
    private function homeLanguageOf(Entry $entry): ?string
    {
        $uri = $entry->uri();
        $default = $this->languages->default();

        return $this->languages->settings()->languages
            ->first(fn (LanguageData $language): bool => $language->code !== $default && $language->homeUri() === $uri)
            ?->code;
    }
}
