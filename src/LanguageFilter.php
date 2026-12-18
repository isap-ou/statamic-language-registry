<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Support\StoredEntryIds;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Fields\Field;
use Statamic\Fields\Value;
use Statamic\Fields\Values;

/**
 * The one rule for which entries a page of one language may show.
 *
 * - An entry of a routable collection: only in its own language.
 * - An entry of a tagged collection: only in the language of its
 *   `language` field; no value counts as the default language.
 * - Anything else (a shared collection, a non-entry value): always.
 *
 * values() applies the rule to the stored entry ids of a set of field values before
 * they augment: `entries` fields, also inside `grid`, `group`, `replicator` and
 * `bard` rows, and in fieldtypes that extend them. An editor picker lists every
 * language, so a page can hold an entry of another language; values() drops it and
 * writes one `debug` log line. The `translation` field of the addon holds the ids of
 * other languages on purpose, so values() keeps it.
 *
 * @see docs/specs/language-registry.md (FR-5)
 */
class LanguageFilter
{
    /**
     * The field of the addon that links an entry to its translations.
     */
    private string $translationHandle = 'translation';

    public function __construct(
        private readonly Languages $languages,
        private readonly Translations $translations,
        private readonly StoredEntryIds $storedIds,
    ) {}

    public function keeps(mixed $entry, ?string $language = null): bool
    {
        $own = $this->translations->of($entry);

        return $own === null || $own === ($language ?? $this->languages->current());
    }

    /**
     * The entries the language may show, re-indexed.
     *
     * @template TEntry
     *
     * @param  iterable<TEntry>  $entries
     * @return Collection<int, TEntry>
     */
    public function filter(iterable $entries, ?string $language = null): Collection
    {
        return collect($entries)->filter(fn (mixed $entry): bool => $this->keeps($entry, $language))->values();
    }

    /**
     * The values with each stored entry id of another language removed. A value that
     * holds no such id stays the same object; with no change at all the same Values
     * object comes back.
     */
    public function values(Values $values, ?string $language = null): Values
    {
        $language ??= $this->languages->current();
        $items = $values->getProxiedInstance();
        $filtered = $items->map(fn (mixed $value, string|int $handle): mixed => $value instanceof Value && $handle !== $this->translationHandle ? $this->value($value, $language) : $value);

        return $filtered->every(fn (mixed $value, string|int $handle): bool => $value === $items->get($handle)) ? $values : new Values($filtered);
    }

    private function value(Value $value, string $language): Value
    {
        $field = $value->fieldtype()?->field();
        $raw = $value->raw();
        $filtered = $field instanceof Field
            ? $this->storedIds->filter($raw, $field, fn (string $id): bool => $this->keepsId($id, $language))
            : $raw;

        if ($filtered === $raw) {
            return $value;
        }

        // Value::shallow() makes a copy, it is not a getter: read the flag itself.
        $isShallow = (fn (): bool => (bool) $this->shallow)->call($value);

        return new ($value::class)($filtered, $value->handle(), $value->fieldtype(), $value->augmentable(), $isShallow);
    }

    private function keepsId(string $id, string $language): bool
    {
        $entry = Entries::find($id);

        if (! $entry instanceof Entry || $this->keeps($entry, $language)) {
            return true;
        }

        Log::debug('language-registry: an entry of another language is dropped from the page.', [
            'entry' => $id,
            'collection' => $entry->collectionHandle(),
            'language' => $this->translations->of($entry),
            'page_language' => $language,
        ]);

        return false;
    }
}
