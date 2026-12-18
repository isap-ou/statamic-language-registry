<?php

namespace Isapp\LanguageRegistry\Listeners;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntryScheduleReached;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\StaticCache;
use Statamic\StaticCaching\Invalidator;

/**
 * Keeps the `translation` link two-way. The editor sets it on either page; when that
 * page is saved, the other page gets the link back.
 *
 * For a saved entry A:
 * - A links to B: B links to A. If B linked to C before, C loses its link.
 * - Every other entry that linked to A (A's old partner D) loses its link, so a
 *   change from D to B, or a cleared field, leaves no one-way link behind.
 * - A link to an entry in the same language writes no back link and is logged; A's
 *   old partner is still freed. The field's validation rule
 *   (Rules\TranslationInOtherLanguage) blocks such a link in the CP.
 * - A is already linked both ways: the partner's cached page is invalidated, because
 *   A may have been published or unpublished.
 * - A is deleted: its partner loses its link (handleDeleted()).
 * - A goes live by its date (handleScheduleReached()): its partner is invalidated.
 * - A is the home of a language and goes live, stops being live or is deleted: the
 *   whole static cache is flushed. Every page without a published translation links the
 *   other language's home in its switcher, or hides the switcher while that home is
 *   not live.
 *
 * It writes with saveQuietly(), so its own writes do not fire EntrySaved again. A quiet
 * save also skips Statamic's static cache invalidation, so each page it writes is
 * invalidated here: its hreflang and language switcher changed.
 * Each broken link writes one `info` line. Not queued: an editor who saves and opens
 * the other page must see the link at once.
 *
 * @see docs/specs/language-registry.md (FR-3)
 */
class SyncTranslationLink
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
        private readonly Translations $translations,
        private readonly Invalidator $invalidator,
    ) {}

    public function handle(EntrySaved $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return;
        }

        $this->flushWhenHomeChanged($entry);

        $target = $this->target($entry);

        foreach ($this->entriesLinkingTo($entry) as $stale) {
            if ($target === null || $stale->id() !== $target->id()) {
                $this->unlink($stale, "its partner [{$entry->id()}] now links elsewhere");
            }
        }

        if ($target !== null) {
            $this->linkBack($entry, $target);
        }
    }

    /**
     * The target of A links back to A. Its old partner, if it linked the target, loses
     * its link.
     */
    private function linkBack(Entry $entry, Entry $target): void
    {
        // The link is already two-way. The partner still shows this entry's state (live
        // or not) in its hreflang and switcher, so its cached page must go.
        if ($this->translations->translationId($target) === $entry->id()) {
            $this->invalidator->invalidate($target);

            return;
        }

        $previous = $this->translations->translationId($target);
        $previousEntry = $previous !== null ? Entries::find($previous) : null;

        if ($previousEntry !== null && $this->translations->translationId($previousEntry) === $target->id()) {
            $this->unlink($previousEntry, "its partner [{$target->id()}] was linked to [{$entry->id()}]");
        }

        $target->set('translation', $entry->id())->saveQuietly();
        $this->invalidator->invalidate($target);
    }

    /**
     * A deleted entry frees its partner: the partner loses its link, and its cached
     * page (hreflang, switcher) goes.
     */
    public function handleDeleted(EntryDeleted $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return;
        }

        foreach ($this->entriesLinkingTo($entry) as $partner) {
            $this->unlink($partner, "its partner [{$entry->id()}] was deleted");
        }

        $language = $this->homeLanguage($entry);

        if ($language !== null) {
            Cache::forget($this->homeStateKey($language));
            $this->flushStaticCache($entry, 'it was deleted');
        }
    }

    /**
     * A dated entry that goes live by its date fires no EntrySaved. Statamic invalidates
     * its own page only, so its partner (hreflang, switcher) is invalidated here.
     */
    public function handleScheduleReached(EntryScheduleReached $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return;
        }

        $id = $this->translations->translationId($entry);
        $partner = $id !== null ? Entries::find($id) : null;

        if ($partner instanceof Entry) {
            $this->invalidator->invalidate($partner);
        }

        $this->flushWhenHomeChanged($entry);
    }

    /**
     * The language whose home page the entry is, or null.
     */
    private function homeLanguage(Entry $entry): ?string
    {
        return collect($this->languages->all())
            ->first(fn (string $language): bool => $entry->uri() === $this->languages->homeUri($language));
    }

    /**
     * The cache key of the last known "the home of this language is live" state.
     */
    private function homeStateKey(string $language): string
    {
        return 'language-registry.home-live.'.$language;
    }

    /**
     * Flushes the static cache when the home of a language went live or stopped being
     * live. Statamic syncs the original state of an entry before it fires its save
     * events, so the last known state is kept in the cache. An unknown state flushes.
     */
    private function flushWhenHomeChanged(Entry $entry): void
    {
        $language = $this->homeLanguage($entry);

        if ($language === null) {
            return;
        }

        $key = $this->homeStateKey($language);
        // The saved entry itself: Translations::home() is memoised for the request.
        $live = $this->translations->isLive($entry);

        if (Cache::get($key) === $live) {
            return;
        }

        Cache::forever($key, $live);
        $this->flushStaticCache($entry, $live ? 'it went live' : 'it is not live any more');
    }

    private function flushStaticCache(Entry $entry, string $reason): void
    {
        StaticCache::flush();

        Log::info("Static cache flushed: the language home [{$entry->id()}] changed: {$reason}.", ['entry' => $entry->id()]);
    }

    /**
     * The entry A links to, when it exists and is in another language of the registry.
     */
    private function target(Entry $entry): ?Entry
    {
        $id = $this->translations->translationId($entry);
        $target = $id !== null && $id !== $entry->id() ? Entries::find($id) : null;

        if ($target === null) {
            return null;
        }

        if ($this->translations->of($target) === null) {
            Log::warning('Translation link ignored: the target has no language.', [
                'entry' => $entry->id(),
                'target' => $target->id(),
            ]);

            return null;
        }

        if ($this->translations->of($target) === $this->translations->of($entry)) {
            Log::warning('Translation link ignored: the target is in the same language.', [
                'entry' => $entry->id(),
                'target' => $target->id(),
            ]);

            return null;
        }

        return $target;
    }

    /**
     * @return iterable<Entry>
     */
    private function entriesLinkingTo(Entry $entry): iterable
    {
        return Entries::query()
            ->whereIn('collection', $this->handles->routableCollections())
            ->where('translation', $entry->id())
            ->get()
            ->reject(fn (Entry $other): bool => $other->id() === $entry->id());
    }

    private function unlink(Entry $entry, string $reason): void
    {
        $entry->remove('translation')->saveQuietly();
        $this->invalidator->invalidate($entry);

        Log::info("Translation link removed from [{$entry->id()}]: {$reason}.", ['entry' => $entry->id()]);
    }
}
