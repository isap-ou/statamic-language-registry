<?php

namespace Isapp\LanguageRegistry\Data;

use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Enums\ChangeFrequency;
use Spatie\LaravelData\Data;

/**
 * The language registry: the saved settings of the addon, checked and with the
 * defaults filled in. Registry::fromSettings() makes it; Languages answers from it.
 *
 * @see docs/specs/language-registry.md (FR-1, FR-10)
 */
class SettingsData extends Data
{
    /**
     * @param  Collection<string, LanguageData>  $languages  keyed by code; the first is the default language
     * @param  Collection<int, PairData>  $collectionPairs
     * @param  Collection<int, PairData>  $navigationPairs
     * @param  Collection<int, PairData>  $globalPairs
     * @param  Collection<int, string>  $taggedCollections
     * @param  Collection<int, string>  $sharedCollections
     * @param  Collection<string, string>  $sharedGlobals  view variable => global set handle
     * @param  Collection<string, float>  $sitemapPriorities  collection handle => priority
     */
    public function __construct(
        public Collection $languages,
        public Collection $collectionPairs,
        public Collection $navigationPairs,
        public Collection $globalPairs,
        public Collection $taggedCollections,
        public Collection $sharedCollections,
        public Collection $sharedGlobals,
        public bool $statamicWeb,
        public bool $web,
        public bool $mirrorStructure,
        public bool $injectHead,
        public bool $injectFormLanguage,
        public bool $assetAlt,
        public ChangeFrequency $sitemapChangefreq,
        public float $sitemapPriority,
        public Collection $sitemapPriorities,
    ) {}

    /**
     * The code of the default language: the first row of the `languages` grid.
     */
    public function defaultLanguage(): string
    {
        return (string) $this->languages->keys()->first();
    }
}
