<?php

namespace Isapp\LanguageRegistry\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Data\LinkWriteData;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\StaticCaching\Invalidator;

/**
 * Writes the `translation` fields that Support\LinkChanges computes, and logs the
 * targets that a save does not link. Listeners\SyncTranslationLink calls it.
 *
 * @see docs/specs/language-registry.md (FR-3)
 */
class LinkWriter
{
    public function __construct(
        private readonly Translations $translations,
        private readonly Invalidator $invalidator,
    ) {}

    /**
     * Saves each field quietly (no listener loop) and invalidates its page.
     *
     * @param  Collection<string, LinkWriteData>  $writes
     */
    public function apply(Collection $writes, string $reason): void
    {
        $writes->each(function (LinkWriteData $write) use ($reason): void {
            $value = $write->value();
            $value === null ? $write->entry->remove('translation') : $write->entry->set('translation', $value);
            $write->entry->saveQuietly();
            $this->invalidator->invalidate($write->entry);

            Log::info("Translation link of [{$write->entry->id()}] rewritten: {$reason}.", ['entry' => $write->entry->id(), 'translation' => $value]);
        });
    }

    /**
     * Logs each stored ID that the save does not link; a missing entry is skipped.
     *
     * @param  list<string>  $ids
     * @param  Collection<int, Entry>  $targets
     */
    public function logIgnored(Entry $entry, array $ids, Collection $targets): void
    {
        $own = $this->translations->of($entry);

        collect($ids)
            ->reject(fn (string $id): bool => $targets->contains(fn (Entry $target): bool => $target->id() === $id))
            ->map(fn (string $id): mixed => Entries::find($id))
            ->filter(fn (mixed $target): bool => $target instanceof Entry)
            ->each(function (Entry $target) use ($entry, $own): void {
                $theirs = $this->translations->of($target);
                $reason = match (true) {
                    $theirs === null => 'the target has no language',
                    $theirs === $own => 'the target is in the same language',
                    default => 'a group has one page per language, and a page of another language links the default language',
                };

                Log::warning("Translation link ignored: {$reason}.", ['entry' => $entry->id(), 'target' => $target->id()]);
            });
    }
}
