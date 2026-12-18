<?php

namespace Isapp\LanguageRegistry\Support;

use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Data\LinkWriteData;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;

/**
 * Which other entries a save of a `translation` link changes, and how. A translation
 * group is anchored on its default-language entry: that entry lists one entry per other
 * language, and each of them links the default-language entry.
 * Listeners\SyncTranslationLink writes the changes; Rules\TranslationInOtherLanguage
 * checks the edit right on the same entries first.
 *
 * @see docs/specs/language-registry.md (FR-3)
 */
class LinkChanges
{
    public function __construct(
        private readonly Handles $handles,
        private readonly Languages $languages,
        private readonly Translations $translations,
    ) {}

    /**
     * The entries of the paired collections whose `translation` field holds the ID, as a
     * string or in a list, without the entry itself. The check runs per entry: the Stache
     * fails on an equality query over a field that holds lists.
     *
     * @return Collection<int, Entry>
     */
    public function linkingTo(string $entryId): Collection
    {
        return Entries::query()
            ->whereIn('collection', $this->handles->routableCollections())
            ->whereNotNull('translation')
            ->get()
            ->filter(fn (Entry $other): bool => $other->id() !== $entryId && in_array($entryId, $this->translations->translationIds($other), true))
            ->values();
    }

    /**
     * The entries a save may link. A default-language entry: the found entries of other
     * languages, one per language (the first wins). An entry of another language: its
     * first target, when that one is in the default language.
     *
     * @param  list<string>  $ids
     * @return Collection<int, Entry>
     */
    public function targets(?string $entryId, ?string $language, array $ids): Collection
    {
        $default = $this->languages->default();
        $found = collect($ids)
            ->reject(fn (string $id): bool => $id === $entryId)
            ->map(fn (string $id): mixed => Entries::find($id))
            ->filter(fn (mixed $target): bool => $target instanceof Entry)
            ->values();

        if ($language === null) {
            return collect();
        }

        if ($language !== $default) {
            return $found->take(1)->filter(fn (Entry $target): bool => $this->translations->of($target) === $default)->values();
        }

        return $found
            ->filter(fn (Entry $target): bool => ! in_array($this->translations->of($target), [null, $default], true))
            ->unique(fn (Entry $target): string => (string) $this->translations->of($target))
            ->values();
    }

    /**
     * The `translation` fields that a save of entry `$entryId` (in `$language`) with
     * these targets rewrites in other entries, keyed by entry ID. A new entry
     * (`$entryId` null) has no old links.
     *
     * - A default-language entry D: each target links D and leaves the list of any other
     *   default-language entry; an entry that linked D and is no target loses the link.
     * - An entry T of another language: T leaves every other list; its target D lists T
     *   instead of D's old entry in T's language, which loses its link.
     *
     * @param  Collection<int, Entry>  $targets
     * @return Collection<string, LinkWriteData>
     */
    public function writes(?string $entryId, ?string $language, Collection $targets): Collection
    {
        $writes = collect();

        if ($language === $this->languages->default()) {
            $this->defaultSave($writes, (string) $entryId, $targets);
        } elseif ($language !== null) {
            $this->twinSave($writes, (string) $entryId, $language, $targets->first());
        }

        return $writes
            ->filter(fn (LinkWriteData $write): bool => $write->ids !== $this->translations->translationIds($write->entry));
    }

    /**
     * The fields that the delete of an entry rewrites: every entry that holds its ID
     * drops it.
     *
     * @return Collection<string, LinkWriteData>
     */
    public function removing(string $entryId): Collection
    {
        $writes = collect();

        $this->linkingTo($entryId)->each(fn (Entry $other) => $this->drop($writes, $other, $entryId));

        return $writes;
    }

    /**
     * The entries that a save changes, for the edit-right check.
     *
     * @param  list<string>  $ids
     * @return Collection<int, Entry>
     */
    public function changedBy(?string $entryId, ?string $language, array $ids): Collection
    {
        return $this->writes($entryId, $language, $this->targets($entryId, $language, $ids))
            ->map(fn (LinkWriteData $write): Entry => $write->entry)
            ->values();
    }

    /**
     * @param  Collection<string, LinkWriteData>  $writes
     * @param  Collection<int, Entry>  $targets
     */
    private function defaultSave(Collection $writes, string $anchorId, Collection $targets): void
    {
        $targetIds = $targets->map(fn (Entry $target): string => (string) $target->id());

        foreach ($targets as $target) {
            collect($this->ids($writes, $target))
                ->reject(fn (string $id): bool => $id === $anchorId)
                ->map(fn (string $id): mixed => Entries::find($id))
                ->filter(fn (mixed $old): bool => $old instanceof Entry)
                ->each(fn (Entry $old) => $this->drop($writes, $old, (string) $target->id()));

            $this->set($writes, $target, [$anchorId]);
        }

        if ($anchorId === '') {
            return;
        }

        $this->linkingTo($anchorId)
            ->reject(fn (Entry $other): bool => $targetIds->contains($other->id()))
            ->each(fn (Entry $other) => $this->drop($writes, $other, $anchorId));
    }

    /**
     * @param  Collection<string, LinkWriteData>  $writes
     */
    private function twinSave(Collection $writes, string $twinId, string $language, ?Entry $anchor): void
    {
        if ($twinId !== '') {
            $this->linkingTo($twinId)
                ->reject(fn (Entry $other): bool => $other->id() === $anchor?->id())
                ->each(fn (Entry $other) => $this->drop($writes, $other, $twinId));
        }

        if ($anchor === null || in_array($twinId, $this->ids($writes, $anchor), true)) {
            return;
        }

        $replaced = collect($this->ids($writes, $anchor))
            ->map(fn (string $id): mixed => Entries::find($id))
            ->filter(fn (mixed $member): bool => $member instanceof Entry && $this->translations->of($member) === $language)
            ->values();

        $replaced->each(fn (Entry $member) => $this->drop($writes, $member, (string) $anchor->id()));
        $kept = collect($this->ids($writes, $anchor))
            ->reject(fn (string $id): bool => $replaced->contains(fn (Entry $member): bool => $member->id() === $id))
            ->values()
            ->all();

        $this->set($writes, $anchor, [...$kept, $twinId]);
    }

    /**
     * The IDs of an entry's field: as this save rewrites them, else as stored.
     *
     * @param  Collection<string, LinkWriteData>  $writes
     * @return list<string>
     */
    private function ids(Collection $writes, Entry $entry): array
    {
        return $writes->get((string) $entry->id())?->ids ?? $this->translations->translationIds($entry);
    }

    /**
     * @param  Collection<string, LinkWriteData>  $writes
     */
    private function drop(Collection $writes, Entry $entry, string $id): void
    {
        $this->set($writes, $entry, collect($this->ids($writes, $entry))->reject(fn (string $own): bool => $own === $id)->values()->all());
    }

    /**
     * @param  Collection<string, LinkWriteData>  $writes
     * @param  list<string>  $ids
     */
    private function set(Collection $writes, Entry $entry, array $ids): void
    {
        $writes->put((string) $entry->id(), new LinkWriteData($entry, $ids));
    }
}
