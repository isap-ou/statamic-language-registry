<?php

namespace Isapp\LanguageRegistry\Data;

use Spatie\LaravelData\Data;

/**
 * One language of the language switcher. `url` is null when the switcher has no page
 * of that language to link.
 *
 * @see docs/specs/language-registry.md (FR-15)
 */
class SwitcherLanguageData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public string $label,
        public string $hreflang,
        public bool $current,
        public bool $default,
        public ?string $url,
    ) {}
}
