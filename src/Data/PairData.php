<?php

namespace Isapp\LanguageRegistry\Data;

use Spatie\LaravelData\Data;

/**
 * One row of a pair grid of the settings page: the twin of a default-language
 * collection, navigation or global set in another language.
 *
 * @see docs/specs/language-registry.md (FR-10)
 */
class PairData extends Data
{
    public function __construct(
        public string $base,
        public string $language,
        public string $twin,
    ) {}
}
