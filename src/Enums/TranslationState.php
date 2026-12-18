<?php

namespace Isapp\LanguageRegistry\Enums;

/**
 * The options of the "Translation" filter of the entry listing.
 *
 * @see docs/specs/language-registry.md (FR-16)
 */
enum TranslationState: string
{
    /** The translation group of the entry lacks a language. */
    case Missing = 'missing';

    /** The group has every language, and a translation is not live yet. */
    case Draft = 'draft';
}
