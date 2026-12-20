<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Data\LanguageData;
use Isapp\LanguageRegistry\Data\PairData;
use Isapp\LanguageRegistry\Data\SettingsData;
use Isapp\LanguageRegistry\Enums\ChangeFrequency;
use Statamic\Addons\Addon;
use Statamic\Addons\AddonRepository;
use Statamic\Addons\FileSettingsRepository;
use Statamic\Contracts\Addons\SettingsRepository;

/**
 * Turns the addon settings (the settings page in the Control Panel, stored in
 * resources/addons/language-registry.yaml) into SettingsData, the registry that
 * Languages reads.
 *
 * - The first language row is the default language and has no prefix. Without rows the
 *   registry has one language, `en`.
 * - A pair row needs a base handle and a known language other than the default. An
 *   empty twin handle is `{base}_{language}`.
 * - A row of shared globals or sitemap priorities without its values is left out.
 *
 * The raw settings are read, so a value is never parsed as Antlers. They are cached:
 * Statamic builds the settings blueprint and resolves Antlers in every value each time it
 * loads addon settings (about 30 ms), and the middleware needs them on every request.
 * The cache keeps a stamp with the values: with Statamic's file driver, the modification
 * time of the settings file, so a file that a deploy changes is read again. A save on the
 * settings page forgets the cache (Listeners\RefreshSettings). With another driver, a
 * change outside the settings page needs forget().
 *
 * The ServiceProvider binds it as a singleton: it keeps no settings in the object, so a
 * long-lived worker reads fresh ones.
 *
 * @see docs/specs/language-registry.md (FR-10)
 */
class Registry
{
    /**
     * A Statamic handle (Statamic\Rules\Handle): the twin handles become file paths.
     */
    private string $handlePattern = '/^[a-zA-Z][a-zA-Z0-9]*(?:_?[a-zA-Z0-9])*$/';

    /**
     * A Laravel locale: the translator refuses `/`, `\\` and `..`.
     */
    private string $localePattern = '/^[A-Za-z0-9_-]+$/';

    /**
     * The cache key of the raw settings and their stamp.
     */
    private string $cacheKey = 'language-registry.settings';

    public function __construct(
        private readonly AddonRepository $addons,
        private readonly string $addonId,
        private readonly Cache $cache,
        private readonly SettingsRepository $repository,
        private readonly Filesystem $files,
    ) {}

    /**
     * The id of the addon: the Composer name of the package.
     */
    public function addonId(): string
    {
        return $this->addonId;
    }

    /**
     * The registry of the saved settings.
     */
    public function settings(): SettingsData
    {
        return $this->fromSettings($this->rawSettings());
    }

    /**
     * The saved settings as the settings page stores them.
     *
     * @return array<string, mixed>
     */
    public function rawSettings(): array
    {
        $addon = $this->addons->get($this->addonId);

        if ($addon === null) {
            return [];
        }

        $stamp = $this->stamp($addon);
        $cached = $this->cache->get($this->cacheKey);

        if (is_array($cached) && array_key_exists('stamp', $cached) && $cached['stamp'] === $stamp && is_array($cached['raw'] ?? null)) {
            return $cached['raw'];
        }

        $raw = (array) $addon->settings()->raw();
        $this->cache->forever($this->cacheKey, ['stamp' => $stamp, 'raw' => $raw]);

        return $raw;
    }

    /**
     * Forgets the cached settings, so the next read loads the saved ones.
     */
    public function forget(): void
    {
        $this->cache->forget($this->cacheKey);
    }

    /**
     * @param  array<string, mixed>  $settings  the settings as the settings page stores them
     */
    public function fromSettings(array $settings): SettingsData
    {
        $languages = $this->languages($settings['languages'] ?? []);
        $others = $languages->keys()->slice(1)->values();

        return new SettingsData(
            languages: $languages,
            collectionPairs: $this->pairs($settings['collection_pairs'] ?? [], $others),
            navigationPairs: $this->pairs($settings['navigation_pairs'] ?? [], $others),
            globalPairs: $this->pairs($settings['global_pairs'] ?? [], $others),
            taggedCollections: $this->handles($settings['tagged_collections'] ?? []),
            sharedCollections: $this->handles($settings['shared_collections'] ?? []),
            sharedGlobals: $this->rows($settings['share_globals'] ?? [])
                ->filter(fn (array $row): bool => $this->handle($row['variable'] ?? null) !== null && $this->handle($row['global'] ?? null) !== null)
                ->mapWithKeys(fn (array $row): array => [(string) $this->handle($row['variable']) => (string) $this->handle($row['global'])]),
            statamicWeb: $this->flag($settings['statamic_web'] ?? null, true),
            web: $this->flag($settings['web'] ?? null, true),
            mirrorStructure: $this->flag($settings['mirror_structure'] ?? null, false),
            injectHead: $this->flag($settings['inject_head'] ?? null, true),
            injectFormLanguage: $this->flag($settings['inject_form_language'] ?? null, true),
            assetAlt: $this->flag($settings['asset_alt'] ?? null, true),
            sitemapChangefreq: ChangeFrequency::tryFrom((string) $this->handle($settings['sitemap_changefreq'] ?? null)) ?? ChangeFrequency::Monthly,
            sitemapPriority: $this->number($settings['sitemap_priority'] ?? null) ?? 0.5,
            sitemapPriorities: $this->rows($settings['sitemap_priorities'] ?? [])
                ->filter(fn (array $row): bool => $this->handle($row['collection'] ?? null) !== null && $this->number($row['priority'] ?? null) !== null)
                ->mapWithKeys(fn (array $row): array => [(string) $this->handle($row['collection']) => (float) $this->number($row['priority'])]),
        );
    }

    /**
     * The handle of the twin of a base handle in a language: the given handle, else
     * `{base}_{language}` with `-` as `_` (`pages_pt_br`), so it is a Statamic handle.
     */
    public function twinHandle(string $base, string $language, mixed $twin = null): string
    {
        return $this->handle($twin) ?? $base.'_'.str_replace('-', '_', $language);
    }

    /**
     * The version of the stored settings: with Statamic's file driver, the modification
     * time of the settings file (null while it does not exist); with another driver, null.
     */
    private function stamp(Addon $addon): ?int
    {
        if (! $this->repository instanceof FileSettingsRepository) {
            return null;
        }

        $path = resource_path("addons/{$addon->slug()}.yaml");

        return $this->files->exists($path) ? $this->files->lastModified($path) : null;
    }

    /**
     * The language rows with a key; the first row of a key wins.
     *
     * @return Collection<string, LanguageData>
     */
    private function languages(mixed $rows): Collection
    {
        $languages = $this->rows($rows)
            ->filter(fn (array $row): bool => $this->handle($row['key'] ?? null) !== null)
            ->unique(fn (array $row): string => (string) $this->handle($row['key']))
            ->values()
            ->mapWithKeys(fn (array $row, int $index): array => [(string) $this->handle($row['key']) => $this->language($row, $index === 0)]);

        return $languages->isNotEmpty() ? $languages : collect([
            'en' => new LanguageData(code: 'en', prefix: '', locale: 'en', hreflang: 'en', og: 'en_US', name: 'English', label: 'EN'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function language(array $row, bool $isDefault): LanguageData
    {
        $code = (string) $this->handle($row['key']);

        return new LanguageData(
            code: $code,
            prefix: $isDefault ? '' : trim((string) ($row['prefix'] ?? $code), '/'),
            locale: $this->locale($row['locale'] ?? null) ?? $code,
            hreflang: $this->handle($row['hreflang'] ?? null) ?? $code,
            og: trim((string) ($row['og'] ?? '')),
            name: trim((string) ($row['name'] ?? '')) ?: $code,
            label: trim((string) ($row['label'] ?? '')) ?: strtoupper($code),
        );
    }

    /**
     * The pair rows with a base and a known language other than the default. The last
     * row of the same base and language wins.
     *
     * @param  Collection<int, string>  $others
     * @return Collection<int, PairData>
     */
    private function pairs(mixed $rows, Collection $others): Collection
    {
        return $this->rows($rows)
            ->filter(fn (array $row): bool => $this->handle($row['base'] ?? null) !== null && $others->containsStrict($this->handle($row['language'] ?? null)))
            ->map(fn (array $row): PairData => new PairData(
                base: (string) $this->handle($row['base']),
                language: (string) $this->handle($row['language']),
                twin: $this->twinHandle((string) $this->handle($row['base']), (string) $this->handle($row['language']), $row['twin'] ?? null),
            ))
            ->filter(fn (PairData $pair): bool => $this->isHandle($pair))
            ->keyBy(fn (PairData $pair): string => $pair->base.'|'.$pair->language)
            ->values();
    }

    /**
     * A twin handle becomes a file path, so a pair with a twin that is not a Statamic
     * handle (`../x`, `a b`) is dropped. The settings page rejects one; this catches a
     * value written into the settings file by hand.
     */
    private function isHandle(PairData $pair): bool
    {
        if (preg_match($this->handlePattern, $pair->twin) === 1) {
            return true;
        }

        Log::warning('language-registry: a pair is ignored: its twin is not a Statamic handle.', ['base' => $pair->base, 'language' => $pair->language]);

        return false;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(mixed $rows): Collection
    {
        return collect(is_array($rows) ? $rows : [])->filter(fn (mixed $row): bool => is_array($row))->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function handles(mixed $value): Collection
    {
        return collect(is_array($value) ? $value : [$value])
            ->map(fn (mixed $handle): ?string => $this->handle($handle))
            ->filter()
            ->values();
    }

    /**
     * A handle from a text value or from the first item of a relationship value.
     */
    private function handle(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = collect($value)->first();
        }

        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    private function locale(mixed $value): ?string
    {
        $locale = $this->handle($value);

        return $locale !== null && preg_match($this->localePattern, $locale) === 1 ? $locale : null;
    }

    private function flag(mixed $value, bool $default): bool
    {
        return $value === null || $value === '' ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
