<?php

namespace Isapp\LanguageRegistry\Enums;

/**
 * The options of the "Translation" filter of the entry listing.
 *
 * @see docs/specs/language-registry.md (FR-16)
 */
enum TranslationState: string
{
    /** The entry has no translation link. */
    case Missing = 'missing';

    /** The entry links a translation that is not live yet. */
    case Draft = 'draft';
}
