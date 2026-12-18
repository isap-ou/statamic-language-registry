<?php

namespace Isapp\LanguageRegistry;

use Statamic\Globals\Variables;

/**
 * The values of one global set in one language, with a per-field fallback.
 * GlobalsLocalizer::for() makes it.
 *
 * The registry (the addon settings) pairs each global set with its twin per language
 * (`site_settings` → `site_settings_ru`). A twin holds only the fields that differ. get() returns the value of the language's set and,
 * when that field is empty or missing, the value of the default language's set.
 * The default language never reads another language's set.
 *
 * The `share_globals` setting gives it to every view (for example as `$settings`), so
 * `$settings?->get('key')` works as with the Statamic Variables object.
 *
 * @see docs/specs/language-registry.md (FR-5)
 */
class LocalizedGlobals
{
    public function __construct(
        private readonly ?Variables $own,
        private readonly ?Variables $fallback,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->own?->get($key);

        if (! $this->isFilled($value)) {
            $value = $this->fallback?->get($key);
        }

        return $this->isFilled($value) ? $value : $default;
    }

    private function isFilled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }
}
