<?php

namespace Isapp\LanguageRegistry;

use InvalidArgumentException;
use Isapp\LanguageRegistry\Data\LanguageData;
use Isapp\LanguageRegistry\Data\SettingsData;
use Statamic\Facades\Site;

/**
 * The languages of the site and the language of the request, from the registry
 * (SettingsData, which Registry makes from the addon settings).
 *
 * The site has its languages on one Statamic site. Handles gives the collections,
 * navigations and global sets of each language. Translations gives the language of an
 * entry and its translation.
 *
 * The ServiceProvider binds it scoped() with the saved settings and seeds it from the
 * request path, so
 * `current()` belongs to one request. Http\Middleware\SetLanguage sets it again for
 * a page. Outside a request (CLI, queue) it is the default language.
 *
 * @see docs/specs/language-registry.md
 */
class Languages
{
    private string $current;

    public function __construct(private readonly SettingsData $settings)
    {
        $this->current = $settings->defaultLanguage();
    }

    /**
     * The registry: every value of the settings page, checked.
     */
    public function settings(): SettingsData
    {
        return $this->settings;
    }

    public function default(): string
    {
        return $this->settings->defaultLanguage();
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return $this->settings->languages->keys()->all();
    }

    public function isKnown(?string $language): bool
    {
        return $language !== null && $this->settings->languages->has($language);
    }

    public function current(): string
    {
        return $this->current;
    }

    public function setCurrent(string $language): void
    {
        if (! $this->isKnown($language)) {
            throw new InvalidArgumentException("Unknown language [{$language}].");
        }

        $this->current = $language;
    }

    public function isDefault(?string $language = null): bool
    {
        return ($language ?? $this->current) === $this->default();
    }

    /**
     * The languages other than the given one (the current one by default).
     *
     * @return list<string>
     */
    public function others(?string $language = null): array
    {
        $language ??= $this->current;

        return $this->settings->languages->keys()->reject(fn (string $other): bool => $other === $language)->values()->all();
    }

    /**
     * The settings of a language (prefix, locale, hreflang, og, name, label), or null
     * for a language that is not in the registry. Without a code: the current language.
     */
    public function language(?string $code = null): ?LanguageData
    {
        return $this->settings->languages->get($code ?? $this->current);
    }

    /**
     * The language of a request path. `ru` and `ru/…` are ru; every other path,
     * `rux` included, is the default language.
     */
    public function fromPath(string $path): string
    {
        $segment = explode('/', trim($path, '/'))[0];

        return $this->settings->languages
            ->first(fn (LanguageData $language): bool => $language->prefix !== '' && $language->prefix === $segment)
            ?->code ?? $this->default();
    }

    /**
     * Prefix a site path with the language segment: `/cases` → `/ru/cases` in ru.
     * The default language has no prefix.
     */
    public function url(string $path = '/', ?string $language = null): string
    {
        $path = '/'.ltrim($path, '/');
        $prefix = $this->language($language)->prefix ?? '';

        if ($prefix === '') {
            return $path;
        }

        return $path === '/' ? '/'.$prefix : '/'.$prefix.$path;
    }

    public function homeUri(?string $language = null): string
    {
        return $this->settings->languages->get($language ?? $this->current)?->homeUri() ?? '/';
    }

    /**
     * The absolute URL of a language's home: the site root (no trailing slash, as url('/'))
     * for a home at `/`, else `<root>` plus the home URI (`<root>/ru`).
     * Built from the registry, so it exists even before the home entry does.
     */
    public function homeUrl(?string $language = null): string
    {
        $uri = $this->homeUri($language);
        $root = rtrim($this->siteUrl(), '/');

        return $uri === '/' ? $root : $root.$uri;
    }

    private function siteUrl(): string
    {
        $url = Site::current()->absoluteUrl();

        return is_string($url) && $url !== '' ? $url : url('/');
    }
}
