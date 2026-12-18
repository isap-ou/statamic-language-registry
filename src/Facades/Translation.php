<?php

namespace Isapp\LanguageRegistry\Facades;

use Illuminate\Support\Facades\Facade;
use Isapp\LanguageRegistry\Translations;

/**
 * Static access to the scoped Translations of the request: the language of an entry and
 * the link to its translation.
 *
 * @method static string|null of(mixed $entry)
 * @method static list<string> translationIds(mixed $entry)
 * @method static string|null translationId(mixed $entry)
 * @method static \Illuminate\Support\Collection<string, \Statamic\Contracts\Entries\Entry> group(mixed $entry)
 * @method static \Statamic\Contracts\Entries\Entry|null translationIn(mixed $entry, string $language)
 * @method static \Statamic\Contracts\Entries\Entry|null translationOf(mixed $entry)
 * @method static \Illuminate\Support\Collection<int, \Isapp\LanguageRegistry\Data\AlternateData> alternates(mixed $entry)
 * @method static string|null switchUrl(mixed $entry = null)
 * @method static \Statamic\Contracts\Entries\Entry|null home(?string $language = null)
 * @method static bool hasLiveHome(?string $language = null)
 * @method static bool isLive(\Statamic\Contracts\Entries\Entry $entry)
 *
 * @see Translations
 */
class Translation extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Translations::class;
    }
}
