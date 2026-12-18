<?php

namespace Isapp\LanguageRegistry\Support;

use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;

/**
 * The languages that the translation group of an entry lacks. Actions\CreateTranslation
 * offers them; Scopes\Untranslated lists the entries that lack one.
 *
 * @see docs/specs/language-registry.md (FR-13, FR-16)
 */
class MissingLanguages
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
        private readonly Translations $translations,
    ) {}

    /**
     * For a default-language entry, every other language with a twin of its collection;
     * for an entry of another language, the default language; minus the languages of
     * the group. Empty for an entry outside the paired collections.
     *
     * @return list<string>
     */
    public function of(Entry $entry): array
    {
        $own = $this->translations->of($entry);

        if ($own === null || ! $this->handles->isRoutable($entry->collectionHandle())) {
            return [];
        }

        $default = $this->languages->default();
        $base = (string) $this->handles->baseCollection($entry->collectionHandle());
        $expected = $own === $default
            ? $this->handles->collectionPairs()->get($base)?->keys()->reject(fn (string $language): bool => $language === $default)->all() ?? []
            : [$default];
        $group = $this->translations->group($entry);

        return collect($expected)->reject(fn (string $language): bool => $group->has($language))->values()->all();
    }
}
