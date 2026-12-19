<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Collection;
use Statamic\Contracts\Query\Builder;
use Statamic\Fields\Value;
use Statamic\Fieldtypes\Link\ArrayableLink;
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
 * get() gives the stored value. value() gives the augmented value: a `link` field
 * gives an ArrayableLink (it casts to the URL of `entry::<id>`), an `assets` field
 * gives assets. When the own set holds a value that augments to nothing (a link to a
 * deleted entry, only deleted assets), value() takes the fallback set. When no set
 * stores a value for the field, value() gives the `default` of the field in the
 * blueprint, as Statamic does for a field with no value; the argument $default comes
 * only after that. withoutFallback() reads the language's own set only.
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
        $value = $this->holding($key)?->get($key);

        return $this->isFilled($value) ? $value : $default;
    }

    /**
     * The augmented value of the first set whose field augments to something, with one
     * `Value` layer taken off. A field that no set fills gives the default of the field,
     * then $default.
     */
    public function value(string $key, mixed $default = null): mixed
    {
        return $this->sets()
            ->lazy()
            ->filter(fn (Variables $variables): bool => $this->isFilled($variables->get($key)))
            ->map(fn (Variables $variables): mixed => $this->augmented($variables, $key))
            ->first(fn (mixed $value): bool => $this->isFilledAugmented($value), fn (): mixed => $this->fieldDefault($key, $default));
    }

    /**
     * The same values without the fallback: only what the language's own set holds.
     * For the default language it is the same set.
     */
    public function withoutFallback(): self
    {
        return new self($this->own, null);
    }

    /**
     * The language's own set when it fills the field, else the fallback set when it
     * fills the field, else null.
     */
    private function holding(string $key): ?Variables
    {
        return $this->sets()->first(fn (Variables $variables): bool => $this->isFilled($variables->get($key)));
    }

    /**
     * The own set, then the fallback set; a missing set is left out.
     *
     * @return Collection<int, Variables>
     */
    private function sets(): Collection
    {
        return collect([$this->own, $this->fallback])->filter()->values();
    }

    /**
     * The augmented `default` of the field, when no set stores a value for it. Statamic
     * puts the default of the blueprint in place of a missing value when it augments.
     * The last set is the default language's set, or the own set when it is alone.
     */
    private function fieldDefault(string $key, mixed $default): mixed
    {
        $sets = $this->sets();

        if ($sets->isEmpty() || $sets->contains(fn (Variables $variables): bool => $this->isFilled($variables->get($key)))) {
            return $default;
        }

        $value = $this->augmented($sets->last(), $key);

        return $this->isFilledAugmented($value) ? $value : $default;
    }

    private function augmented(Variables $variables, string $key): mixed
    {
        $value = $variables->augmentedValue($key);

        return $value instanceof Value ? $value->value() : $value;
    }

    /**
     * True when an augmented value holds something. A link with no URL, an empty query,
     * an empty collection and an empty scalar hold nothing.
     */
    private function isFilledAugmented(mixed $value): bool
    {
        return match (true) {
            $value instanceof ArrayableLink => $this->isFilled($value->url()),
            $value instanceof Builder => $value->count() > 0,
            $value instanceof Collection => $value->isNotEmpty(),
            default => $this->isFilled($value),
        };
    }

    private function isFilled(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }
}
