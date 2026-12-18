<?php

namespace Isapp\LanguageRegistry\View;

use Illuminate\View\View;
use Isapp\LanguageRegistry\Sitemap\SitemapEntries;

/**
 * Gives the sitemap view of pecotamic/sitemap the `$alternates` of every translated
 * page, keyed by its absolute URL. An application override of the view gets them too.
 *
 * @see docs/specs/language-registry.md (FR-6)
 */
class SitemapAlternates
{
    public function __construct(private readonly SitemapEntries $entries) {}

    public function compose(View $view): void
    {
        $view->with('alternates', $this->entries->alternates());
    }
}
