<?php

namespace Isapp\LanguageRegistry\Listeners;

use Isapp\LanguageRegistry\ImageAlt;
use Isapp\LanguageRegistry\Languages;
use Statamic\Events\AssetContainerBlueprintFound;

/**
 * Adds an alt field per language to the asset blueprints at runtime, while the setting
 * `asset_alt` is on: `alt_{language}` (ImageAlt::field()) for each language other than
 * the default one. The `alt` field of the default language is the field of Statamic.
 *
 * Only a blueprint with an `alt` field gets them: a container without alt texts (for
 * example documents) stays as it is. A field that the blueprint already has stays as
 * it is. A save in the blueprint editor of the CP writes the fields into the file; from
 * then on the field of the file wins.
 *
 * @see docs/specs/language-registry.md (FR-18)
 */
class EnsureAltFields
{
    public function __construct(
        private readonly Languages $languages,
        private readonly ImageAlt $imageAlt,
    ) {}

    public function handle(AssetContainerBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;

        if (! $this->languages->settings()->assetAlt || ! $blueprint->hasField('alt')) {
            return;
        }

        collect($this->languages->others($this->languages->default()))
            ->each(function (string $language) use ($blueprint): void {
                $handle = $this->imageAlt->field($language);

                if (! $blueprint->hasField($handle)) {
                    $blueprint->ensureField($handle, $this->field($language));
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function field(string $language): array
    {
        $name = $this->languages->language($language)->name ?? $language;

        return [
            'type' => 'text',
            'display' => __('language-registry::fields.alt', ['language' => $name]),
            'instructions' => __('language-registry::fields.alt_instructions', ['language' => $name]),
        ];
    }
}
