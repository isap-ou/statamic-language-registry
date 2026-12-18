<?php

namespace Isapp\LanguageRegistry\Listeners;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Support\LinkChanges;
use Isapp\LanguageRegistry\Support\LinkWriter;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Events\EntryDeleted;
use Statamic\Events\EntrySaved;
use Statamic\Events\EntryScheduleReached;
use Statamic\Facades\StaticCache;
use Statamic\StaticCaching\Invalidator;

/**
 * Keeps the translation group linked both ways. The default-language entry D lists one
 * entry per other language; each of them links D. The editor sets the link on either
 * side; when that entry is saved, the other entries get the link back.
 *
 * For a saved entry A:
 * - Support\LinkChanges computes every field that the save rewrites, and
 *   Support\LinkWriter writes them: the back links, an old member that loses its
 *   place, an entry that linked A and is no target any more.
 * - A target in the same language, without a language, or outside the default language
 *   for a non-default entry gets no back link and is logged. The field's validation
 *   rule (Rules\TranslationInOtherLanguage) blocks such a link in the CP. It also blocks
 *   a CP save that would change an entry the user may not edit.
 * - Every other member of A's group is invalidated in the static cache, because A may
 *   have been linked, published or unpublished.
 * - A is deleted: every entry that holds its ID drops it (handleDeleted()).
 * - A goes live by its date (handleScheduleReached()): the group is invalidated.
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
        private readonly LinkChanges $changes,
        private readonly LinkWriter $writer,
    ) {}

    public function handle(EntrySaved $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return;
        }

        $this->flushWhenHomeChanged($entry);

        $id = (string) $entry->id();
        $language = $this->translations->of($entry);
        $ids = $this->translations->translationIds($entry);
        $targets = $this->changes->targets($id, $language, $ids);

        $this->writer->logIgnored($entry, $ids, $targets);
        $this->writer->apply($this->changes->writes($id, $language, $targets), "the links of [{$id}] changed");
        $this->invalidateGroup($entry);
    }

    /**
     * A deleted entry leaves its group: every entry that holds its ID drops it, and its
     * cached page (hreflang, switcher) goes.
     */
    public function handleDeleted(EntryDeleted $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return;
        }

        $this->writer->apply($this->changes->removing((string) $entry->id()), "[{$entry->id()}] was deleted");

        $language = $this->homeLanguage($entry);

        if ($language !== null) {
            Cache::forget($this->homeStateKey($language));
            $this->flushStaticCache($entry, 'it was deleted');
        }
    }

    /**
     * A dated entry that goes live by its date fires no EntrySaved. Statamic invalidates
     * its own page only, so the other members of its group (hreflang, switcher) are
     * invalidated here.
     */
    public function handleScheduleReached(EntryScheduleReached $event): void
    {
        $entry = $event->entry;

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return;
        }

        $this->invalidateGroup($entry);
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
     * Every other member of the entry's group: its hreflang and switcher show this entry.
     */
    private function invalidateGroup(Entry $entry): void
    {
        $this->translations->group($entry)
            ->reject(fn (Entry $member): bool => $member->id() === $entry->id())
            ->each(fn (Entry $member) => $this->invalidator->invalidate($member));
    }
}
