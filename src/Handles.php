<?php

namespace Isapp\LanguageRegistry;

use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Data\PairData;
use Isapp\LanguageRegistry\Data\SettingsData;

/**
 * The handles of the collections, navigations and global sets in each language.
 *
 * A pair is keyed by the handle of the default language: `services` => [uk => services,
 * ru => services_ru]. Every method takes the handle of either language. A handle the
 * registry does not know comes back unchanged.
 *
 * The ServiceProvider binds it scoped(): the language of a call is the current language
 * of the request (Languages) unless the call names one.
 *
 * @see docs/specs/language-registry.md
 */
class Handles
{
    /** @var Collection<string, Collection<string, string>> base handle => language => handle */
    private Collection $collections;

    /** @var Collection<string, Collection<string, string>> */
    private Collection $navigations;

    /** @var Collection<string, Collection<string, string>> */
    private Collection $globals;

    public function __construct(private readonly SettingsData $settings, private readonly Languages $languages)
    {
        $this->collections = $this->pairMap($settings->collectionPairs);
        $this->navigations = $this->pairMap($settings->navigationPairs);
        $this->globals = $this->pairMap($settings->globalPairs);
    }

    /**
     * The routable collection of a language. Takes the handle of either language.
     */
    public function collection(string $handle, ?string $language = null): string
    {
        return $this->map($this->collections, $handle, $language);
    }

    public function navigation(string $handle, ?string $language = null): string
    {
        return $this->map($this->navigations, $handle, $language);
    }

    public function globalSet(string $handle, ?string $language = null): string
    {
        return $this->map($this->globals, $handle, $language);
    }

    /**
     * The default-language handle of a routable collection: `services_ru` → `services`.
     * A handle the registry does not know comes back unchanged.
     */
    public function baseCollection(?string $handle): ?string
    {
        return $handle === null ? null : $this->base($this->collections, $handle);
    }

    /**
     * The language of a routable collection, or null for any other collection.
     */
    public function collectionLanguage(string $handle): ?string
    {
        $language = $this->collections
            ->map(fn (Collection $pair): string|false => $pair->search($handle, strict: true))
            ->first(fn (string|false $language): bool => $language !== false);

        return $language === null ? null : (string) $language;
    }

    /**
     * Every routable collection handle, of all languages.
     *
     * @return list<string>
     */
    public function routableCollections(): array
    {
        return $this->collections->flatten()->values()->all();
    }

    /**
     * The routable collections by base handle: base => language => handle.
     *
     * @return Collection<string, Collection<string, string>>
     */
    public function collectionPairs(): Collection
    {
        return $this->collections;
    }

    /**
     * The navigations by base handle: base => language => handle.
     *
     * @return Collection<string, Collection<string, string>>
     */
    public function navigationPairs(): Collection
    {
        return $this->navigations;
    }

    /**
     * The global sets by base handle: base => language => handle.
     *
     * @return Collection<string, Collection<string, string>>
     */
    public function globalPairs(): Collection
    {
        return $this->globals;
    }

    public function isRoutable(?string $handle): bool
    {
        return $handle !== null && $this->collectionLanguage($handle) !== null;
    }

    public function isTagged(?string $handle): bool
    {
        return $this->settings->taggedCollections->containsStrict($handle);
    }

    public function isShared(?string $handle): bool
    {
        return $this->settings->sharedCollections->containsStrict($handle);
    }

    /**
     * @param  Collection<string, Collection<string, string>>  $pairs
     */
    private function map(Collection $pairs, string $handle, ?string $language): string
    {
        $base = $this->base($pairs, $handle);

        return (string) ($pairs->get($base)?->get($language ?? $this->languages->current()) ?? $handle);
    }

    /**
     * @param  Collection<string, Collection<string, string>>  $pairs
     */
    private function base(Collection $pairs, string $handle): string
    {
        $base = $pairs->search(fn (Collection $pair): bool => $pair->containsStrict($handle));

        return $base === false ? $handle : (string) $base;
    }

    /**
     * The pair rows by base handle, each with the base as the default-language handle.
     *
     * @param  Collection<int, PairData>  $pairs
     * @return Collection<string, Collection<string, string>>
     */
    private function pairMap(Collection $pairs): Collection
    {
        return $pairs
            ->groupBy(fn (PairData $pair): string => $pair->base)
            ->map(fn (Collection $rows, string $base): Collection => collect([$this->settings->defaultLanguage() => $base])
                ->merge($rows->mapWithKeys(fn (PairData $pair): array => [$pair->language => $pair->twin])));
    }
}
