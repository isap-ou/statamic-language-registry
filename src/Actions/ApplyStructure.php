<?php

namespace Isapp\LanguageRegistry\Actions;

use Isapp\LanguageRegistry\Support\StructureSync;
use Statamic\Actions\Action;
use Statamic\Contracts\Structures\Nav as NavContract;

/**
 * "Apply structure to other languages" on a structured collection or a navigation of
 * the default language: the tree of each twin takes the order of the base tree
 * (StructureSync). The settings toggle `mirror_structure` runs the same after each
 * save of a base tree (Listeners\MirrorStructure).
 *
 * @see docs/specs/language-registry.md (FR-17)
 */
class ApplyStructure extends Action
{
    public function __construct(private readonly StructureSync $sync)
    {
        parent::__construct();
    }

    public static function title()
    {
        return __('language-registry::actions.apply_structure');
    }

    public function visibleTo($item)
    {
        return $this->sync->twins($item)->isNotEmpty();
    }

    /**
     * The user may change the tree of every twin. A base without twins gives no right.
     */
    public function authorize($user, $item)
    {
        $twins = $this->sync->twins($item);

        return $twins->isNotEmpty() && $twins->every(
            fn ($twin): bool => $user->can($twin instanceof NavContract ? 'edit' : 'reorder', $twin),
        );
    }

    public function confirmationText()
    {
        return __('language-registry::actions.apply_structure_confirmation');
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) Statamic's Action fixes the signature.
     */
    public function run($items, $values)
    {
        foreach ($items as $item) {
            $this->sync->apply($item);
        }

        return __('language-registry::actions.apply_structure_done');
    }
}
