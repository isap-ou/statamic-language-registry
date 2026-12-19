# Changelog

All notable changes to `isapp/statamic-language-registry`. Earlier versions: see the git tags.

## 1.3.1 — 2026-12-19

### Fixed

- The settings text for global set pairs says that a new twin starts empty, with the blueprint of its base.

## 1.3.0 — 2026-12-19

### Added

- Image alt text per language (FR-18). Every asset blueprint with an `alt` field gets `alt_{language}` for each other language. The new toggle `asset_alt` (Site tab, section Images) turns this on or off. It is on by default.
- `ImageAlt::for($source, $fallback)` and the facade `Facades\ImageAlt` give the alt of an image in the current language. An empty alt gives the fallback text, never the alt of another language.
