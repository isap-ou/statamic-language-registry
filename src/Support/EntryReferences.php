<?php

namespace Isapp\LanguageRegistry\Support;

use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;

/**
 * Points the `entries` fields of copied data to the entries of another language.
 *
 * An entry of a paired collection in another language becomes its translation in the
 * target language; an entry without such a translation is left out. An entry of the
 * target language, of a collection that is not paired, or that does not exist stays.
 * The fields inside grid, group, replicator and Bard sets count too.
 *
 * @see docs/specs/language-registry.md (FR-13)
 */
class EntryReferences
{
    public function __construct(
        private readonly Handles $handles,
        private readonly Translations $translations,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function translate(array $data, Fields $fields, string $language): array
    {
        $all = $fields->all();

        return collect($data)
            ->map(fn (mixed $value, string|int $handle): mixed => $all->has($handle) ? $this->value($value, $all->get($handle), $language) : $value)
            ->reject(fn (mixed $value): bool => $value === null)
            ->all();
    }

    private function value(mixed $value, Field $field, string $language): mixed
    {
        if (! is_array($value)) {
            return $field->type() === 'entries' && is_string($value) ? $this->entryId($value, $language) : $value;
        }

        return match ($field->type()) {
            'entries' => collect($value)
                ->map(fn (mixed $id): mixed => is_string($id) ? $this->entryId($id, $language) : $id)
                ->reject(fn (mixed $id): bool => $id === null)
                ->unique()
                ->values()
                ->all(),
            'grid' => $this->rows($value, fn (array $row): array => $this->translate($row, $field->fieldtype()->fields(), $language)),
            'group' => $this->translate($value, $field->fieldtype()->fields(), $language),
            'replicator' => $this->rows($value, fn (array $set): array => $this->set($set, $field, $language)),
            'bard' => $this->rows($value, fn (array $node): array => $this->bardNode($node, $field, $language)),
            default => $value,
        };
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @param  callable(array<array-key, mixed>): array<array-key, mixed>  $map
     * @return array<array-key, mixed>
     */
    private function rows(array $rows, callable $map): array
    {
        return collect($rows)->map(fn (mixed $row): mixed => is_array($row) ? $map($row) : $row)->all();
    }

    /**
     * @param  array<array-key, mixed>  $set
     * @return array<array-key, mixed>
     */
    private function set(array $set, Field $field, string $language): array
    {
        $type = $set['type'] ?? null;

        return is_string($type) ? $this->translate($set, $field->fieldtype()->fields($type), $language) : $set;
    }

    /**
     * A Bard set keeps its values in `attrs.values`; text nodes have no fields.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private function bardNode(array $node, Field $field, string $language): array
    {
        $values = $node['attrs']['values'] ?? null;

        if (($node['type'] ?? null) !== 'set' || ! is_array($values)) {
            return $node;
        }

        $node['attrs']['values'] = $this->set($values, $field, $language);

        return $node;
    }

    private function entryId(string $id, string $language): ?string
    {
        $entry = Entries::find($id);

        if (! $entry instanceof Entry || ! $this->handles->isRoutable($entry->collectionHandle()) || $this->translations->of($entry) === $language) {
            return $id;
        }

        $translationId = $this->translations->translationId($entry);
        $translation = $translationId === null ? null : Entries::find($translationId);

        return $translation instanceof Entry && $this->translations->of($translation) === $language ? $translation->id() : null;
    }
}
