<?php

namespace Isapp\LanguageRegistry\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;

/**
 * Checks the `languages` grid of the settings page: the keys are unique and look
 * like `uk`, `pt-br` or `pt_br`; the first row (the default language) has no prefix;
 * every other row has a unique prefix. A key becomes part of a twin handle
 * (`pages_pt_br`), so it has no double or trailing `-` or `_`.
 *
 * @see docs/specs/language-registry.md (FR-10)
 */
class LanguageRows implements ValidationRule
{
    /**
     * What a language key looks like: `uk`, `pt-br`. Registry::twinHandle() turns it
     * into a Statamic handle part.
     */
    private string $keyPattern = '/^[a-z][a-z0-9]*(?:[_-][a-z0-9]+)*$/';

    /**
     * What a prefix looks like: `ru`, `pt-br`.
     */
    private string $pattern = '/^[a-z][a-z0-9_-]*$/';

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) Laravel's ValidationRule fixes the signature.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $rows = collect(is_array($value) ? $value : [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(fn (array $row): array => ['key' => trim((string) ($row['key'] ?? '')), 'prefix' => trim((string) ($row['prefix'] ?? ''), '/ ')])
            ->values();

        $rows->each(function (array $row, int $index) use ($rows, $fail): void {
            $earlier = $rows->take($index);

            collect([$this->keyError($row, $earlier), $this->prefixError($row, $index, $earlier)])
                ->filter()
                ->each(fn (string $message) => $fail($message));
        });
    }

    /**
     * @param  array{key: string, prefix: string}  $row
     * @param  Collection<int, array{key: string, prefix: string}>  $earlier
     */
    private function keyError(array $row, Collection $earlier): ?string
    {
        if (! preg_match($this->keyPattern, $row['key'])) {
            return __('language-registry::validation.language_key', ['key' => $row['key']]);
        }

        return $earlier->pluck('key')->containsStrict($row['key'])
            ? __('language-registry::validation.language_key_taken', ['key' => $row['key']])
            : null;
    }

    /**
     * The first row (the default language) has no prefix; every other row has a unique one.
     *
     * @param  array{key: string, prefix: string}  $row
     * @param  Collection<int, array{key: string, prefix: string}>  $earlier
     */
    private function prefixError(array $row, int $index, Collection $earlier): ?string
    {
        if ($index === 0) {
            return $row['prefix'] === '' ? null : __('language-registry::validation.default_prefix');
        }

        if (! preg_match($this->pattern, $row['prefix'])) {
            return __('language-registry::validation.prefix', ['key' => $row['key']]);
        }

        return $earlier->pluck('prefix')->containsStrict($row['prefix'])
            ? __('language-registry::validation.prefix_taken', ['prefix' => $row['prefix']])
            : null;
    }
}
