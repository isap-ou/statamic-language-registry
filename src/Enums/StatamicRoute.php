<?php

namespace Isapp\LanguageRegistry\Enums;

/**
 * The names of the Statamic routes that the addon must know.
 */
enum StatamicRoute: string
{
    /** The route that renders the nocache regions of a statically cached page. */
    case Nocache = 'statamic.nocache';
}
