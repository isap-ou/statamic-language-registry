<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Collection;

/**
 * The one rule for which entries a page of one language may show.
 *
 * - An entry of a routable collection: only in its own language.
 * - An entry of a tagged collection: only in the language of its
 *   `language` field; no value counts as the default language.
 * - Anything else (a shared collection, a non-entry value): always.
 *
 * @see docs/specs/language-registry.md (FR-5)
 */
class LanguageFilter
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Translations $translations,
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
}
