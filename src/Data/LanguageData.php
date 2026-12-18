<?php

namespace Isapp\LanguageRegistry\Data;

use Spatie\LaravelData\Data;

/**
 * One language of the registry: one row of the `languages` grid of the settings page,
 * with the defaults filled in. The default language has no prefix.
 *
 * @see docs/specs/language-registry.md (FR-10)
 */
class LanguageData extends Data
{
    public function __construct(
        public string $code,
        public string $prefix,
        public string $locale,
        public string $hreflang,
        public string $og,
        public string $name,
        public string $label,
    ) {}

    /**
     * The URI of the home page of the language: `/` or `/{prefix}`.
     */
    public function homeUri(): string
    {
        return '/'.$this->prefix;
    }
}
