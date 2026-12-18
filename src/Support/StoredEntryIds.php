<?php

namespace Isapp\LanguageRegistry\Support;

use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fieldtypes\Bard;
use Statamic\Fieldtypes\Entries;
use Statamic\Fieldtypes\Grid;
use Statamic\Fieldtypes\Group;
use Statamic\Fieldtypes\Replicator;

/**
 * Walks the stored value of one field and removes the entry ids that a test refuses:
 * `entries` fields, also inside `grid`, `group`, `replicator` and `bard` rows (legacy
 * Bard rows too), and in fieldtypes that extend them. The value keeps its shape.
 * LanguageFilter::values() uses it.
 *
 * @see docs/specs/language-registry.md (FR-5)
 */
class StoredEntryIds
{
    /**
     * The stored value without the entry ids that `$keeps` refuses. A dropped single id
     * becomes `[]`, not null: Statamic puts the field default in place of null.
     *
     * @param  callable(string): bool  $keeps
     */
    public function filter(mixed $raw, Field $field, callable $keeps): mixed
    {
        $fieldtype = $field->fieldtype();

        if ($fieldtype instanceof Entries) {
            return match (true) {
                is_string($raw) => $keeps($raw) ? $raw : [],
                is_array($raw) => $this->ids($raw, $keeps),
                default => $raw,
            };
        }

        if (! is_array($raw)) {
            return $raw;
        }

        return match (true) {
            $fieldtype instanceof Bard => $this->rows($raw, fn (array $node): array => $this->bardNode($node, $fieldtype, $keeps)),
            $fieldtype instanceof Replicator => $this->rows($raw, fn (array $set): array => $this->set($set, $fieldtype, $keeps)),
            $fieldtype instanceof Grid => $this->rows($raw, fn (array $row): array => $this->fields($row, $fieldtype->fields(), $keeps)),
            $fieldtype instanceof Group => $this->fields($raw, $fieldtype->fields(), $keeps),
            default => $raw,
        };
    }

    private function fields(array $data, Fields $fields, callable $keeps): array
    {
        $all = $fields->all();

        return collect($data)
            ->map(fn (mixed $value, string|int $handle): mixed => $all->has($handle) ? $this->filter($value, $all->get($handle), $keeps) : $value)
            ->all();
    }

    private function rows(array $rows, callable $map): array
    {
        return collect($rows)->map(fn (mixed $row): mixed => is_array($row) ? $map($row) : $row)->all();
    }

    private function set(array $set, Replicator $fieldtype, callable $keeps): array
    {
        $type = $set['type'] ?? null;

        return is_string($type) ? $this->fields($set, $fieldtype->fields($type), $keeps) : $set;
    }

    /**
     * A Bard node: a `set` node holds its values in `attrs.values`. A legacy row (before
     * Bard stored ProseMirror) is the set itself, typed by its set handle; a text node
     * has no set fields, so it stays the same.
     */
    private function bardNode(array $node, Bard $fieldtype, callable $keeps): array
    {
        $values = $node['attrs']['values'] ?? null;

        if (($node['type'] ?? null) !== 'set') {
            return $this->set($node, $fieldtype, $keeps);
        }

        if (is_array($values)) {
            $node['attrs']['values'] = $this->set($values, $fieldtype, $keeps);
        }

        return $node;
    }

    /**
     * The kept ids. The same array when all are kept, so a caller can tell nothing changed.
     */
    private function ids(array $ids, callable $keeps): array
    {
        $kept = collect($ids)->filter(fn (mixed $id): bool => ! is_string($id) || $keeps($id))->values()->all();

        return count($kept) === count($ids) ? $ids : $kept;
    }
}
