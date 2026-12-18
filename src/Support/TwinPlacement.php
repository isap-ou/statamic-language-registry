<?php

namespace Isapp\LanguageRegistry\Support;

use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Entries\Entry;
use Statamic\Structures\Page;

/**
 * Puts a new translation into the tree of its structured twin collection.
 *
 * @see docs/specs/language-registry.md (FR-13)
 */
class TwinPlacement
{
    public function __construct(private readonly StructureMirror $mirror) {}

    /**
     * Puts the copy into the tree of a structured twin. The copy of the base root always
     * becomes the twin root; the old twin root stays as a top-level page. A child goes
     * under the twin of its parent, unless that twin is the root, which cannot have
     * children. Anything else goes to the end. Statamic adds a new entry to the end of
     * the tree when it reads the tree, so the copy is taken out first.
     */
    public function place(Entry $original, Entry $copy, CollectionContract $target, string $language): void
    {
        if (! $target->hasStructure()) {
            return;
        }

        $tree = $target->structure()->in($copy->locale());
        $page = $original->structure()?->in($original->locale())->find($original->id());
        $others = collect($tree->tree())->reject(fn (array $node): bool => ($node['entry'] ?? null) === $copy->id())->values()->all();
        $tree->tree($others);

        if ($page?->isRoot() && $target->structure()->expectsRoot()) {
            $tree->tree([['entry' => $copy->id()], ...$others])->save();

            return;
        }

        $parentTwin = $this->parentTwin($page, $language);
        $rootTwin = $tree->root()['entry'] ?? null;
        $placed = $parentTwin !== null && $parentTwin !== $rootTwin && $tree->find($parentTwin) !== null ? $tree->appendTo($parentTwin, $copy) : $tree->append($copy);
        $placed->save();
    }

    /**
     * The twin in `$language` of the parent page, or null for a root page, a top-level
     * page and a parent without a twin.
     */
    private function parentTwin(?Page $page, string $language): ?string
    {
        $parent = $page === null || $page->isRoot() ? null : $page->parent();

        return $parent === null || $parent->isRoot() ? null : $this->mirror->twinId($parent->id(), $language);
    }
}
