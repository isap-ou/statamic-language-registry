<?php

namespace Isapp\LanguageRegistry\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Static access to the scoped Handles of the request: the collections, navigations and
 * global sets of each language.
 *
 * @method static string collection(string $handle, ?string $language = null)
 * @method static string navigation(string $handle, ?string $language = null)
 * @method static string globalSet(string $handle, ?string $language = null)
 * @method static string|null baseCollection(?string $handle)
 * @method static string|null collectionLanguage(string $handle)
 * @method static list<string> routableCollections()
 * @method static \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<string, string>> collectionPairs()
 * @method static \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<string, string>> navigationPairs()
 * @method static \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<string, string>> globalPairs()
 * @method static bool isRoutable(?string $handle)
 * @method static bool isTagged(?string $handle)
 * @method static bool isShared(?string $handle)
 *
 * @see \Isapp\LanguageRegistry\Handles
 */
class Handles extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Isapp\LanguageRegistry\Handles::class;
    }
}
