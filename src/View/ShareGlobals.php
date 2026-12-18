<?php

namespace Isapp\LanguageRegistry\View;

use Illuminate\View\View;
use Isapp\LanguageRegistry\GlobalsLocalizer;
use Isapp\LanguageRegistry\Languages;

/**
 * Gives every view the global sets of the `share_globals` setting in the current
 * language, unless the view already has a variable of that name or Laravel shares one
 * with every view (`errors`, `__env`). The settings are
 * read per request, so a change on the settings page applies at once.
 *
 * @see docs/specs/language-registry.md (FR-5)
 */
class ShareGlobals
{
    public function __construct(
        private readonly Languages $languages,
        private readonly GlobalsLocalizer $globals,
    ) {}

    public function compose(View $view): void
    {
        $this->languages->settings()->sharedGlobals
            ->reject(fn (string $handle, string $variable): bool => $view->offsetExists($variable) || collect($view->getFactory()->getShared())->has($variable))
            ->each(fn (string $handle, string $variable) => $view->with($variable, $this->globals->for($handle)));
    }
}
