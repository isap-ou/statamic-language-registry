<?php

namespace Isapp\LanguageRegistry\Sitemap;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Data\AlternateData;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Collection as Collections;
use Statamic\Facades\Entry as Entries;

/**
 * What the sitemap of pecotamic/sitemap needs beyond its defaults:
 * - propertiesOf(): changefreq and priority per collection (values from the sitemap
 *   settings of the addon);
 * - alternates(): the hreflang alternates of each translated pair, keyed by the
 *   absolute URL, for the sitemap view of this package (View\SitemapAlternates). It
 *   reads the entries that the sitemap lists: the collections of
 *   `pecotamic.sitemap.entry_types` (null means all), and no redirect. A redirect
 *   has the URL of its target, so it would put its pair on the row of that target.
 *
 * @see docs/specs/language-registry.md (FR-6)
 */
class SitemapEntries
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
        private readonly Translations $translations,
        private readonly Repository $config,
    ) {}

    /**
     * The callable for the config key `pecotamic.sitemap.properties`.
     *
     * It is static because pecotamic calls the config value as `$callback($entry)`, and
     * a config value must stay a plain array for `config:cache`. So it takes the
     * service from the container (see "Code rules" in the spec).
     *
     * @return array{changefreq: string, priority: float}|null
     */
    public static function properties(mixed $entry): ?array
    {
        return app(self::class)->propertiesOf($entry);
    }

    /**
     * The changefreq and the priority of an entry, in the format of pecotamic/sitemap.
     *
     * @return array{changefreq: string, priority: float}|null
     */
    public function propertiesOf(mixed $entry): ?array
    {
        if (! $entry instanceof Entry) {
            return null;
        }

        $settings = $this->languages->settings();
        $base = $this->handles->baseCollection($entry->collectionHandle());

        return [
            'changefreq' => $settings->sitemapChangefreq->value,
            'priority' => (float) $settings->sitemapPriorities->get((string) $base, $settings->sitemapPriority),
        ];
    }

    /**
     * @return Collection<string, Collection<int, AlternateData>>
     */
    public function alternates(): Collection
    {
        // A status query needs collections that exist. An empty whereIn() matches every
        // collection in Statamic.
        $collections = collect($this->handles->routableCollections())->intersect(Collections::handles());
        $listed = $this->config->get('pecotamic.sitemap.entry_types');

        if (is_array($listed)) {
            $collections = $collections->intersect($listed);
        }

        if ($collections->isEmpty()) {
            return collect();
        }

        return Entries::query()
            ->whereIn('collection', $collections->values()->all())
            ->whereNotNull('translation')
            ->whereStatus('published')
            ->get()
            ->reject(fn (Entry $entry): bool => $entry->isRedirect())
            ->mapWithKeys(fn (Entry $entry): array => [(string) $entry->absoluteUrl() => $this->translations->alternates($entry)])
            ->filter(fn (Collection $alternates): bool => $alternates->isNotEmpty());
    }
}
