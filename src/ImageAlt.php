<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Collection;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Contracts\Query\Builder;
use Statamic\Facades\Asset;
use Statamic\Fields\Value;

/**
 * The alt text of an image in a language. One asset serves every language, so the asset
 * blueprints hold one alt field per language: `alt` for the default language (the field
 * of Statamic) and `alt_{language}` for each other language (Listeners\EnsureAltFields
 * adds them while the setting `asset_alt` is on).
 *
 * The ServiceProvider binds it scoped(): the language of a call is the current language
 * of the request (Languages) unless the call names one.
 *
 * @see docs/specs/language-registry.md (FR-18)
 */
class ImageAlt
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Registry $registry,
    ) {}

    /**
     * The alt text of an image in a language (the current one by default), trimmed. An
     * empty alt or an asset that is not found gives the trimmed fallback: never the alt
     * of another language.
     *
     * @param  mixed  $source  an asset, a Statamic Value, an assets query or collection (the first
     *                         asset counts), an asset id (`container::path`) or URL, or null
     * @param  string  $fallback  the text of the page for an image without an alt in the language
     */
    public function for(mixed $source, string $fallback = '', ?string $language = null): string
    {
        $alt = $this->asset($source)?->get($this->field($language));

        // An alt that YAML reads as a number (`alt: 2024`) is text too.
        $alt = is_int($alt) || is_float($alt) ? (string) $alt : $alt;

        return is_string($alt) && trim($alt) !== '' ? trim($alt) : trim($fallback);
    }

    /**
     * The handle of the alt field of a language (the current one by default): `alt` for
     * the default language, else `alt_{language}` with `-` as `_` (`alt_pt_br`).
     */
    public function field(?string $language = null): string
    {
        $language ??= $this->languages->current();

        return $this->languages->isDefault($language) ? 'alt' : $this->registry->twinHandle('alt', $language);
    }

    /**
     * The asset of a source. Asset::find() gives a new object on each call, so the asset
     * is read once and not kept.
     */
    private function asset(mixed $source): ?AssetContract
    {
        if ($source instanceof Value) {
            $source = $source->value();
        }

        // get(), not first(): an OrderedQueryBuilder sends first() to its inner query,
        // which does not keep the order of the field.
        if ($source instanceof Builder) {
            $source = $source->get();
        }

        if ($source instanceof Collection) {
            $source = $source->first();
        }

        if (is_string($source) && $source !== '') {
            $source = Asset::find($source);
        }

        return $source instanceof AssetContract ? $source : null;
    }
}
