<?php

namespace Isapp\LanguageRegistry\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Data\PairData;
use Isapp\LanguageRegistry\Data\SettingsData;
use Isapp\LanguageRegistry\Enums\TreeKind;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\ImageAlt;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Registry;
use Isapp\LanguageRegistry\Support\StructureMirror;
use Isapp\LanguageRegistry\Support\TwinRoutes;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Events\AddonSettingsSaved;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;
use Statamic\Facades\Site;

/**
 * The new-language wizard. After the settings page is saved, it creates every twin
 * that a pair names and that does not exist yet:
 * - a collection with the settings and the blueprints of its base, and the route of
 *   the base under the language prefix. A structured base gives a structured twin;
 *   when the base has a root page, the root of the twin is the home of the language.
 *   A mounted base gives a twin mounted on the twin of its mount page, if it has one.
 * - a navigation with the collections, the depth and the tree of its base (each entry
 *   node points to the twin of its entry; a node without a twin is left out).
 * - a global set with the blueprint and the values of its base.
 *
 * It never changes or deletes what exists. It logs what it creates.
 *
 * The registry of the request was read before the save. The listener puts the saved
 * settings into the container and forgets Languages, Handles, Translations and ImageAlt,
 * so the next read gets the saved settings.
 *
 * @see docs/specs/language-registry.md (FR-12)
 */
class CreateLanguageTwins
{
    public function __construct(
        private readonly Registry $registry,
        private readonly TwinRoutes $routes,
        private readonly Container $container,
    ) {}

    public function handle(AddonSettingsSaved $event): void
    {
        if ($event->settings->addon()->id() !== $this->registry->addonId()) {
            return;
        }

        $settings = $this->registry->fromSettings($event->settings->raw());
        $this->container->instance(SettingsData::class, $settings);
        $this->container->forgetInstance(Languages::class);
        $this->container->forgetInstance(Handles::class);
        $this->container->forgetInstance(Translations::class);
        $this->container->forgetInstance(ImageAlt::class);

        $languages = $this->container->make(Languages::class);
        $handles = $this->container->make(Handles::class);
        $mirror = $this->container->make(StructureMirror::class);

        $settings->collectionPairs->each(fn (PairData $pair) => $this->createCollection($languages, $mirror, $pair));
        $settings->navigationPairs->each(fn (PairData $pair) => $this->createNavigation($languages, $handles, $mirror, $pair));
        $settings->globalPairs->each(fn (PairData $pair) => $this->createGlobalSet($pair->base, $pair->twin));
    }

    private function createCollection(Languages $languages, StructureMirror $mirror, PairData $pair): void
    {
        [$base, $language, $handle] = [$pair->base, $pair->language, $pair->twin];
        $source = Collection::findByHandle($base);

        if ($source === null || Collection::findByHandle($handle) !== null) {
            return;
        }

        $twin = Collection::make($handle)
            ->title($source->title().' ('.($languages->language($language)->name ?? $language).')')
            ->icon($source->icon())
            ->template($source->template())
            ->layout($source->layout())
            ->dated($source->dated())
            ->sortField($source->sortField())
            ->sortDirection($source->sortDirection())
            ->requiresSlugs($source->requiresSlugs())
            ->titleFormats($source->titleFormats())
            ->defaultPublishState($source->defaultPublishState())
            ->pastDateBehavior($source->pastDateBehavior())
            ->futureDateBehavior($source->futureDateBehavior())
            ->revisionsEnabled($source->revisionsEnabled())
            ->taxonomies($source->taxonomies()->map->handle()->all())
            ->cascade($source->cascade()->all())
            ->routes($this->twinRoute($languages, $source, $language));

        if ($source->hasStructure()) {
            $twin->structureContents($source->structureContents());
        }

        $mount = $source->mount();
        $twinMount = $mount === null ? null : $mirror->twinId((string) $mount->id(), $language);

        if ($twinMount !== null) {
            $twin->mount($twinMount);
        }

        $this->copyBlueprints($base, $handle);
        $twin->save();

        Log::info("language-registry: created the collection [{$handle}] for [{$language}] from [{$base}].");
    }

    /**
     * The base route under the prefix. A `{mount}` route keeps the mount path of the
     * base until the twin hangs under a twin mount page (FR-12).
     */
    private function twinRoute(Languages $languages, CollectionContract $source, string $language): ?string
    {
        $site = Site::default()->handle();
        $route = $source->route($site);

        return $route === null || $route === '' ? null : $this->routes->prefixed($route, $languages->language($language)->prefix ?? $language, (string) $source->uri($site));
    }

    /**
     * Copies the entry blueprints of the base. The `translation` field of a base
     * blueprint links to the twin, so it stays out: EnsureLanguageFields adds the
     * right one at runtime.
     */
    private function copyBlueprints(string $base, string $handle): void
    {
        foreach (Blueprint::in('collections/'.$base) as $blueprint) {
            if (Blueprint::find('collections.'.$handle.'.'.$blueprint->handle()) !== null) {
                continue;
            }

            Blueprint::make($blueprint->handle())
                ->setNamespace('collections.'.$handle)
                ->setContents($this->withoutField($blueprint->contents(), 'translation'))
                ->save();
        }
    }

    private function createNavigation(Languages $languages, Handles $handles, StructureMirror $mirror, PairData $pair): void
    {
        [$base, $language, $handle] = [$pair->base, $pair->language, $pair->twin];
        $source = Nav::findByHandle($base);

        if ($source === null || Nav::findByHandle($handle) !== null) {
            return;
        }

        $twin = Nav::make($handle)
            ->title($source->title().' ('.($languages->language($language)->name ?? $language).')')
            ->collections($this->twinCollections($handles, $source->collections()->map->handle()->all(), $language))
            ->maxDepth($source->maxDepth())
            ->expectsRoot($source->expectsRoot());
        $twin->save();

        $site = Site::default()->handle();
        $tree = $source->in($site)?->tree() ?? [];

        if ($tree !== []) {
            $twin->makeTree($site, $mirror->map($tree, $language, TreeKind::Navigation))->save();
        }

        Log::info("language-registry: created the navigation [{$handle}] for [{$language}] from [{$base}].");
    }

    /**
     * @param  list<string>  $collections
     * @return list<string>
     */
    private function twinCollections(Handles $handles, array $collections, string $language): array
    {
        return collect($collections)
            ->map(fn (string $collection): string => $handles->isRoutable($collection) ? $handles->collection($collection, $language) : $collection)
            ->unique()
            ->values()
            ->all();
    }

    private function createGlobalSet(string $base, string $handle): void
    {
        $source = GlobalSet::findByHandle($base);

        if ($source === null || GlobalSet::findByHandle($handle) !== null) {
            return;
        }

        $blueprint = $source->blueprint();

        if ($blueprint !== null && Blueprint::find('globals.'.$handle) === null) {
            Blueprint::make($handle)->setNamespace('globals')->setContents($blueprint->contents())->save();
        }

        // The twin starts empty: LocalizedGlobals falls back per field, so a twin holds
        // only what differs. Copied values would hide every later change of the base.
        $twin = GlobalSet::make($handle)->title($source->title().' ('.$handle.')');
        $twin->save();
        $twin->inDefaultSite()->save();

        Log::info("language-registry: created the global set [{$handle}] from [{$base}].");
    }

    /**
     * @param  array<string, mixed>  $contents
     * @return array<string, mixed>
     */
    private function withoutField(array $contents, string $handle): array
    {
        foreach ($contents['tabs'] ?? [] as $tab => $tabContents) {
            foreach ($tabContents['sections'] ?? [] as $section => $sectionContents) {
                $contents['tabs'][$tab]['sections'][$section]['fields'] = collect($sectionContents['fields'] ?? [])
                    ->reject(fn (array $field): bool => ($field['handle'] ?? null) === $handle)
                    ->values()
                    ->all();
            }
        }

        return $contents;
    }
}
