<?php

namespace Isapp\LanguageRegistry\Enums;

/**
 * What a tree belongs to. A navigation node has its own id; a collection node is only
 * its entry.
 */
enum TreeKind: string
{
    case Collection = 'collection';
    case Navigation = 'navigation';
}
