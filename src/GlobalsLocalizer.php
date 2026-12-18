<?php

namespace Isapp\LanguageRegistry;

use Statamic\Facades\GlobalSet;

/**
 * Gives the values of a global set in a language (LocalizedGlobals): the twin of the
 * set in that language, with the set of the default language as the fallback. The
 * default language never reads another language's set.
 *
 * @see docs/specs/language-registry.md (FR-5)
 */
class GlobalsLocalizer
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
    ) {}

    /**
     * The set `$handle` (a default-language handle) in `$language` (the current one by default).
     */
    public function for(string $handle, ?string $language = null): LocalizedGlobals
    {
        $language ??= $this->languages->current();
        $fallback = GlobalSet::findByHandle($this->handles->globalSet($handle, $this->languages->default()))?->inDefaultSite();

        if ($this->languages->isDefault($language)) {
            return new LocalizedGlobals($fallback, null);
        }

        $own = GlobalSet::findByHandle($this->handles->globalSet($handle, $language))?->inDefaultSite();

        return new LocalizedGlobals($own, $fallback);
    }
}
