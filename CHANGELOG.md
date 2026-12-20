# Changelog

All notable changes to `isapp/statamic-language-registry`. Earlier versions: see the git tags.

## 1.4.0 — 2026-12-20

### Changed

- The raw settings are cached in the default cache store (`language-registry.settings`). Statamic builds the settings blueprint and resolves Antlers in every value each time it loads addon settings, which cost about 30 ms on every request, also for a page from the static cache. With Statamic's file driver, a changed `resources/addons/language-registry.yaml` is read again by itself. With another driver, a change outside the settings page needs `Registry::forget()`.

### Fixed

- A save of the settings page flushes the static cache. The settings change the markup of every page.
- A redirect is no translation: hreflang, the switcher, the sitemap alternates and the translation filter skip it.
- The sitemap alternates leave out what the sitemap leaves out (`pecotamic.sitemap.exclude_urls` and `pecotamic.sitemap.filter`).

### Upgrade

- A test of a site that writes the addon settings without the settings page calls `app(\Isapp\LanguageRegistry\Registry::class)->forget()` after the write.

## 1.3.1 — 2026-12-19

### Fixed

- The settings text for global set pairs says that a new twin starts empty, with the blueprint of its base.

## 1.3.0 — 2026-12-19

### Added

- Image alt text per language (FR-18). Every asset blueprint with an `alt` field gets `alt_{language}` for each other language. The new toggle `asset_alt` (Site tab, section Images) turns this on or off. It is on by default.
- `ImageAlt::for($source, $fallback)` and the facade `Facades\ImageAlt` give the alt of an image in the current language. An empty alt gives the fallback text, never the alt of another language.
