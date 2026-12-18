<?php

namespace Isapp\LanguageRegistry\Support;

use Illuminate\Support\Collection as Items;
use Isapp\LanguageRegistry\Enums\TreeKind;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Structures\Nav as NavContract;
use Statamic\Facades\Collection;
use Statamic\Facades\Nav;
use Statamic\Facades\Site;

/**
 * Gives the order of a tree of the default language to the trees of its twins
 * (StructureMirror::mirror()). The action "Apply structure to other languages" and,
 * with `mirror_structure` on, the save of a base tree run it.
 *
 * @see docs/specs/language-registry.md (FR-17)
 */
class StructureSync
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
        private readonly StructureMirror $mirror,
    ) {}

    /**
     * Mirrors the tree of a base collection or navigation into all its twins. A twin
     * tree is saved only when its order changes. A base without structured twins (or
     * without a structure) changes nothing.
     */
    public function apply(CollectionContract|NavContract $base): void
    {
        $twins = $this->twins($base);

        if ($twins->isEmpty()) {
            return;
        }

        $baseTree = ($base instanceof NavContract ? $base : $base->structure())->in(Site::default()->handle())?->tree() ?? [];

        $twins->each(fn (CollectionContract|NavContract $twin, string $language) => $this->applyTo($baseTree, $twin, $language));
    }

    /**
     * Mirrors the base tree into one twin and saves the twin tree when its order changes.
     *
     * @param  list<array<string, mixed>>  $baseTree
     */
    private function applyTo(array $baseTree, CollectionContract|NavContract $twin, string $language): void
    {
        $site = Site::default()->handle();
        $navigation = $twin instanceof NavContract;
        $structure = $navigation ? $twin : $twin->structure();
        $tree = $structure->in($site) ?? $structure->makeTree($site);
        $root = $structure->expectsRoot() ? ($tree->tree()[0]['entry'] ?? null) : null;
        $mirrored = $this->mirror->mirror(
            $baseTree,
            $tree->tree(),
            $language,
            $navigation ? TreeKind::Navigation : TreeKind::Collection,
            $root === null ? null : (string) $root,
            $navigation ? null : $twin->handle(),
        );

        if ($mirrored !== $tree->tree()) {
            $tree->tree($mirrored)->save();
        }
    }

    /**
     * The structured twins of a structured base collection or of a base navigation,
     * keyed by language. Anything else has none.
     *
     * @return Items<string, CollectionContract|NavContract>
     */
    public function twins(mixed $item): Items
    {
        $isNav = $item instanceof NavContract;

        if (! $isNav && ! ($item instanceof CollectionContract && $item->hasStructure())) {
            return collect();
        }

        $pair = ($isNav ? $this->handles->navigationPairs() : $this->handles->collectionPairs())->get($item->handle());

        if ($pair === null) {
            return collect();
        }

        return $pair
            ->except($this->languages->default())
            ->map(fn (string $handle): CollectionContract|NavContract|null => $isNav ? Nav::findByHandle($handle) : Collection::findByHandle($handle))
            ->filter(fn (CollectionContract|NavContract|null $twin): bool => $twin !== null && ($isNav || $twin->hasStructure()));
    }
}
