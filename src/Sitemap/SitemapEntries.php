<?php

namespace Isapp\LanguageRegistry\Sitemap;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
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
 *   It also leaves out what the sitemap leaves out (`pecotamic.sitemap.exclude_urls`
 *   and `pecotamic.sitemap.filter`, as pecotamic's Generator applies them), and an
 *   alternate that points to such an entry: the sitemap may not link a URL it hides.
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
        private readonly Container $container,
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
        $entryTypes = $this->config->get('pecotamic.sitemap.entry_types');

        if (is_array($entryTypes)) {
            $collections = $collections->intersect($entryTypes);
        }

        if ($collections->isEmpty()) {
            return collect();
        }

        $listed = Entries::query()
            ->whereIn('collection', $collections->values()->all())
            ->whereNotNull('translation')
            ->whereStatus('published')
            ->get()
            ->reject(fn (Entry $entry): bool => $entry->isRedirect())
            ->filter(fn (Entry $entry): bool => $this->isListed($entry))
            ->values();
        $urls = $listed->mapWithKeys(fn (Entry $entry): array => [(string) $entry->absoluteUrl() => true]);

        return $listed
            ->mapWithKeys(fn (Entry $entry): array => [(string) $entry->absoluteUrl() => $this->listedAlternates($entry, $urls)])
            ->filter(fn (Collection $alternates): bool => $alternates->isNotEmpty());
    }

    /**
     * The alternates of an entry that point to listed URLs. None when fewer than two
     * languages are left or when the `x-default` URL is gone: the rule of
     * Translations::alternates().
     *
     * @param  Collection<string, bool>  $urls  the listed absolute URLs
     * @return Collection<int, AlternateData>
     */
    private function listedAlternates(Entry $entry, Collection $urls): Collection
    {
        $alternates = $this->translations->alternates($entry)
            ->filter(fn (AlternateData $alternate): bool => $urls->has($alternate->url))
            ->values();
        $languages = $alternates->reject(fn (AlternateData $alternate): bool => $alternate->hreflang === 'x-default');

        return $languages->count() < 2 || $languages->count() === $alternates->count() ? collect() : $alternates;
    }

    /**
     * False when the sitemap leaves the entry out: a pattern of
     * `pecotamic.sitemap.exclude_urls` matches its URL, or the callable (or class) of
     * `pecotamic.sitemap.filter` returns false for it.
     */
    private function isListed(Entry $entry): bool
    {
        $url = (string) $entry->url();
        $excluded = collect((array) $this->config->get('pecotamic.sitemap.exclude_urls', []))
            ->contains(fn (mixed $pattern): bool => is_string($pattern) && preg_match($pattern, $url) === 1);

        if ($excluded) {
            return false;
        }

        $filter = $this->config->get('pecotamic.sitemap.filter');

        if (is_string($filter) && class_exists($filter)) {
            $filter = $this->container->make($filter);
        }

        return ! is_callable($filter) || (bool) $filter($entry);
    }
}
