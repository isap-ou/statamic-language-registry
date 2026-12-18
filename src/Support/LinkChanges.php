<?php

namespace Isapp\LanguageRegistry\Support;

use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;

/**
 * Which other entries a save of a `translation` link changes. Listeners\SyncTranslationLink
 * writes them; Rules\TranslationInOtherLanguage checks the edit right on them first.
 *
 * @see docs/specs/language-registry.md (FR-3)
 */
class LinkChanges
{
    public function __construct(
        private readonly Handles $handles,
        private readonly Translations $translations,
    ) {}

    /**
     * The entries of the paired collections that link to this entry, without itself.
     *
     * @return Collection<int, Entry>
     */
    public function linkingTo(string $entryId): Collection
    {
        return Entries::query()
            ->whereIn('collection', $this->handles->routableCollections())
            ->where('translation', $entryId)
            ->get()
            ->reject(fn (Entry $other): bool => $other->id() === $entryId)
            ->values();
    }

    /**
     * The entries that a save of entry `$entryId` with a link to `$target` changes:
     * - the target, unless it already links back;
     * - the old partner of the target, when it links to the target;
     * - every other entry that links to `$entryId` (its old partners).
     * A new entry (`$entryId` null) has no old partners.
     *
     * @return Collection<int, Entry>
     */
    public function changedBy(?string $entryId, ?Entry $target): Collection
    {
        $oldPartners = $entryId === null ? collect() : $this->linkingTo($entryId)
            ->reject(fn (Entry $partner): bool => $partner->id() === $target?->id());

        if ($target === null || $this->translations->translationId($target) === $entryId) {
            return $oldPartners->values();
        }

        return collect([$target, $this->oldPartnerOf($target, $entryId)])
            ->filter()
            ->merge($oldPartners)
            ->unique(fn (Entry $entry): string => (string) $entry->id())
            ->values();
    }

    /**
     * The entry the target links to, when that entry links back to the target and is
     * not the saved entry.
     */
    private function oldPartnerOf(Entry $target, ?string $entryId): ?Entry
    {
        $id = $this->translations->translationId($target);
        $partner = $id !== null && $id !== $entryId ? Entries::find($id) : null;

        return $partner instanceof Entry && $this->translations->translationId($partner) === $target->id() ? $partner : null;
    }
}
