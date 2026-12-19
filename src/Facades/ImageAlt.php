<?php

namespace Isapp\LanguageRegistry\Facades;

use Illuminate\Support\Facades\Facade;
use Isapp\LanguageRegistry\ImageAlt as ImageAltService;

/**
 * Static access to the scoped ImageAlt of the request: the alt text of an image in the
 * current language.
 *
 * @method static string for(mixed $source, string $fallback = '', ?string $language = null)
 * @method static string field(?string $language = null)
 *
 * @see ImageAltService
 */
class ImageAlt extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ImageAltService::class;
    }
}
