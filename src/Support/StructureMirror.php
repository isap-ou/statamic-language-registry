<?php

namespace Isapp\LanguageRegistry\Support;

use Isapp\LanguageRegistry\Enums\TreeKind;
use Isapp\LanguageRegistry\Translations;
use Statamic\Facades\Entry;
use Statamic\Support\Str;

/**
 * Turns a tree of the default language into the tree of another language.
 *
 * An entry node becomes the node of its twin: the entry that the `translation` field
 * links, when that entry is in the target language (draft or published). A node whose
 * entry has no twin is left out and its children move up one level. A navigation node
 * without an entry (a URL or a text node) is copied with a new id.
 *
 * @see docs/specs/language-registry.md (FR-12, FR-17)
 */
class StructureMirror
{
    public function __construct(private readonly Translations $translations) {}

    /**
     * The ID of the twin of `$entryId` in `$language`, or null.
     */
    public function twinId(string $entryId, string $language): ?string
    {
        $entry = Entry::find($entryId);
        $twinId = $entry === null ? null : $this->translations->translationId($entry);
        $twin = $twinId === null ? null : Entry::find($twinId);

        return $twin !== null && $this->translations->of($twin) === $language ? $twin->id() : null;
    }

    /**
     * The base tree with each entry node mapped to its twin in `$language`.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return list<array<string, mixed>>
     */
    public function map(array $tree, string $language, TreeKind $kind = TreeKind::Collection): array
    {
        return collect($tree)->flatMap(function (array $node) use ($language, $kind): array {
            $children = $this->map($node['children'] ?? [], $language, $kind);
            $entryId = $node['entry'] ?? null;

            if ($entryId !== null) {
                $twinId = $this->twinId((string) $entryId, $language);

                if ($twinId === null) {
                    return $children;
                }

                $node['entry'] = $twinId;
            }

            if ($kind === TreeKind::Navigation) {
                $node['id'] = (string) Str::uuid();
            }

            return [$this->withChildren($node, $children)];
        })->values()->all();
    }

    /**
     * The twin tree in the order of the base tree. A twin page takes the place of its
     * base page and keeps its own node (id, title, data). Twin pages that no base page
     * matches stay at the end, in their old order; so do navigation nodes without an
     * entry. The `$root` entry (the root of the twin, if any) stays first and has no
     * children: Statamic refuses a root with children, so they move up to the top
     * level after it. With `$collection`, only
     * twins in that collection take part (the `/ru` home inside `pages` stays out of
     * the tree of `pages_ru`).
     *
     * @param  list<array<string, mixed>>  $base
     * @param  list<array<string, mixed>>  $twin
     * @return list<array<string, mixed>>
     */
    public function mirror(array $base, array $twin, string $language, TreeKind $kind = TreeKind::Collection, ?string $root = null, ?string $collection = null): array
    {
        $nodes = [];
        $this->indexNodes($twin, $nodes);

        $placed = [];
        $seen = [];
        $rebuilt = $this->rebuild($base, $language, $kind, $nodes, $placed, $collection);
        $tree = [...$rebuilt, ...$this->remaining($twin, $placed, $seen)];

        if ($root === null || (($tree[0]['entry'] ?? null) === $root && ! isset($tree[0]['children']))) {
            return $tree;
        }

        return [$nodes[$root][0] ?? ['entry' => $root], ...$this->without($tree, (string) $root)];
    }

    /**
     * A navigation may show one entry more than once: each base node takes the next
     * twin node of that entry, or a new one. A collection tree holds an entry once.
     *
     * @param  list<array<string, mixed>>  $base
     * @param  array<string, list<array<string, mixed>>>  $nodes  twin nodes by entry ID, without children
     * @param  array<string, int>  $placed  how many nodes of each twin entry are placed
     * @return list<array<string, mixed>>
     */
    private function rebuild(array $base, string $language, TreeKind $kind, array $nodes, array &$placed, ?string $collection): array
    {
        return collect($base)->flatMap(function (array $node) use ($language, $kind, $nodes, &$placed, $collection): array {
            $children = $this->rebuild($node['children'] ?? [], $language, $kind, $nodes, $placed, $collection);
            $twinId = isset($node['entry']) ? $this->twinId((string) $node['entry'], $language) : null;

            if ($twinId !== null && $collection !== null && Entry::find($twinId)?->collectionHandle() !== $collection) {
                $twinId = null;
            }

            $count = $twinId === null ? 0 : ($placed[$twinId] ?? 0);

            if ($twinId === null || ($count > 0 && $kind === TreeKind::Collection)) {
                return $children;
            }

            $placed[$twinId] = $count + 1;
            $twinNode = $nodes[$twinId][$count] ?? ($kind === TreeKind::Navigation ? ['id' => (string) Str::uuid(), 'entry' => $twinId] : ['entry' => $twinId]);

            return [$this->withChildren($twinNode, $children)];
        })->values()->all();
    }

    /**
     * The twin nodes that rebuild() did not place, with their unplaced children. The
     * nodes of an entry are counted in the order of indexNodes(): the first `$placed`
     * of them are placed.
     *
     * @param  list<array<string, mixed>>  $twin
     * @param  array<string, int>  $placed
     * @param  array<string, int>  $seen
     * @return list<array<string, mixed>>
     */
    private function remaining(array $twin, array $placed, array &$seen): array
    {
        return collect($twin)->flatMap(function (array $node) use ($placed, &$seen): array {
            $children = $this->remaining($node['children'] ?? [], $placed, $seen);
            $entryId = isset($node['entry']) ? (string) $node['entry'] : null;

            if ($entryId !== null) {
                $seen[$entryId] = ($seen[$entryId] ?? 0) + 1;

                if ($seen[$entryId] <= ($placed[$entryId] ?? 0)) {
                    return $children;
                }
            }

            return [$this->withChildren($node, $children)];
        })->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $tree
     * @param  array<string, list<array<string, mixed>>>  $nodes
     */
    private function indexNodes(array $tree, array &$nodes): void
    {
        foreach ($tree as $node) {
            $this->indexNodes($node['children'] ?? [], $nodes);

            if (isset($node['entry'])) {
                unset($node['children']);
                $nodes[(string) $node['entry']][] = $node;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $tree
     * @return list<array<string, mixed>>
     */
    private function without(array $tree, string $entryId): array
    {
        return collect($tree)->flatMap(function (array $node) use ($entryId): array {
            $children = $this->without($node['children'] ?? [], $entryId);

            return ($node['entry'] ?? null) === $entryId ? $children : [$this->withChildren($node, $children)];
        })->values()->all();
    }

    /**
     * The node with these children; a node without children has no `children` key.
     *
     * @param  array<string, mixed>  $node
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function withChildren(array $node, array $children): array
    {
        unset($node['children']);

        return $children === [] ? $node : [...$node, 'children' => $children];
    }
}
