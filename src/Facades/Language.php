<?php

namespace Isapp\LanguageRegistry\Facades;

use Illuminate\Support\Facades\Facade;
use Isapp\LanguageRegistry\Languages;

/**
 * Static access to the scoped Languages of the request: the languages and the current one.
 *
 * @method static \Isapp\LanguageRegistry\Data\SettingsData settings()
 * @method static string default()
 * @method static bool isKnown(?string $language)
 * @method static string current()
 * @method static void setCurrent(string $language)
 * @method static bool isDefault(?string $language = null)
 * @method static list<string> all()
 * @method static list<string> others(?string $language = null)
 * @method static \Isapp\LanguageRegistry\Data\LanguageData|null language(?string $code = null)
 * @method static string fromPath(string $path)
 * @method static string url(string $path = '/', ?string $language = null)
 * @method static string homeUri(?string $language = null)
 * @method static string homeUrl(?string $language = null)
 *
 * @see Languages
 */
class Language extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Languages::class;
    }
}
