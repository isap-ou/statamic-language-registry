<?php

namespace Isapp\LanguageRegistry\Scopes;

use Isapp\LanguageRegistry\Enums\TranslationState;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Translations;
use Statamic\Facades\Entry;
use Statamic\Query\Scopes\Filter;

/**
 * The filter "Translation" in the entry listing of a paired collection:
 * - `missing`: entries without a translation (no link);
 * - `draft`: entries linked to a translation that is not live yet.
 *
 * Select all in `missing` → "Create translation" copies them at once.
 *
 * @see docs/specs/language-registry.md (FR-16)
 */
class Untranslated extends Filter
{
    protected static $handle = 'language_translation';

    public function __construct(
        private readonly Handles $handles,
        private readonly Translations $translations,
    ) {}

    public static function title()
    {
        return __('language-registry::filters.translation');
    }

    public function fieldItems()
    {
        return [
            'translation' => [
                'type' => 'radio',
                'options' => collect(TranslationState::cases())
                    ->mapWithKeys(fn (TranslationState $state): array => [$state->value => $this->label($state)])
                    ->all(),
            ],
        ];
    }

    public function visibleTo($key)
    {
        return $key === 'entries' && $this->handles->isRoutable($this->context['collection'] ?? null);
    }

    public function apply($query, $values)
    {
        $query->whereIn('id', $this->matchingIds($this->state($values)));
    }

    public function badge($values)
    {
        return $this->label($this->state($values));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function state(array $values): TranslationState
    {
        return TranslationState::tryFrom((string) ($values['translation'] ?? '')) ?? TranslationState::Missing;
    }

    private function label(TranslationState $state): string
    {
        return __('language-registry::filters.'.$state->value);
    }

    /**
     * The IDs of the entries of the collection that match. The link may point to any
     * entry, so the check runs per entry, not in the query.
     *
     * @return list<string>
     */
    private function matchingIds(TranslationState $state): array
    {
        return Entry::query()
            ->where('collection', $this->context['collection'] ?? null)
            ->get()
            ->filter(fn ($entry): bool => match ($state) {
                TranslationState::Missing => ! $this->isLinked($entry),
                TranslationState::Draft => $this->isLinked($entry) && $this->translations->translationOf($entry) === null,
            })
            ->map(fn ($entry): string => $entry->id())
            ->values()
            ->all();
    }

    private function isLinked(mixed $entry): bool
    {
        $id = $this->translations->translationId($entry);

        return $id !== null && Entry::find($id) !== null;
    }
}
