<?php

namespace Isapp\LanguageRegistry\Data;

use Spatie\LaravelData\Data;

/**
 * One hreflang alternate of a page: `<link rel="alternate" hreflang="…" href="…">`.
 *
 * @see docs/specs/language-registry.md (FR-4)
 */
class AlternateData extends Data
{
    public function __construct(
        public string $hreflang,
        public string $url,
    ) {}
}
