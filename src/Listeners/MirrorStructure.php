<?php

namespace Isapp\LanguageRegistry\Listeners;

use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Support\StructureSync;
use Statamic\Events\CollectionTreeSaved;
use Statamic\Events\NavTreeSaved;

/**
 * With the settings toggle `mirror_structure` on, a saved tree of a default-language
 * collection or navigation gives its order to the trees of the twins. A twin tree is
 * no base, so its save does not mirror again.
 *
 * @see docs/specs/language-registry.md (FR-17)
 */
class MirrorStructure
{
    public function __construct(
        private readonly Languages $languages,
        private readonly StructureSync $sync,
    ) {}

    public function handleCollectionTree(CollectionTreeSaved $event): void
    {
        if ($this->languages->settings()->mirrorStructure) {
            $this->sync->apply($event->tree->collection());
        }
    }

    public function handleNavTree(NavTreeSaved $event): void
    {
        if ($this->languages->settings()->mirrorStructure) {
            $this->sync->apply($event->tree->structure());
        }
    }
}
