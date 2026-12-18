## Statamic Language Registry

- `isapp/statamic-language-registry` runs several languages on one Statamic site (one entry in `resources/sites.yaml`). Each language has its own collections and a URL prefix: the default language at `/`, another one under `/ru`.
- The registry lives in the addon settings: the CP page **Tools → Addons → Language Registry → Settings**, stored in `resources/addons/language-registry.yaml`. There is no config file. Ask the services `Isapp\LanguageRegistry\Languages` (languages, current language, URLs), `Handles` (handles per language) and `Translations` (entry language, translation links); their facades are `Facades\Language`, `Facades\Handles` and `Facades\Translation`. Never hard-code a prefix, a collection suffix or a language key such as `/ru`, `_ru` or `'ru'`.
- A save of the settings creates the missing twin collections, navigations and global sets. The addon adds the `translation` and `language` fields to the blueprints at runtime: do not add them to a blueprint file.
- The translations of an entry form a group, linked by the `translation` field: the default-language entry lists one entry per other language, each of them links it. Set it on one side only: the listener writes the back links. Hreflang and the switcher show every published page of the group.
- The addon adds `<html lang>`, the hreflang alternates, `og:locale` and the hidden form `language` input to each page. Do not add them to a template again. Use `@{{ language_switcher }}` for the switcher.
- A tagged collection (for example reviews) has one entry per language. Filter it with `LanguageFilter`.
- Global text per language: the global set of another language holds only what differs. Inject `Isapp\LanguageRegistry\GlobalsLocalizer` and read it with `for('handle')->get('key')`.
- Test the content of the site with the `Isapp\LanguageRegistry\Testing\AssertsLanguageRegistry` trait.
- Always activate the `language-registry-development` skill when you add a language, a paired or tagged collection, a navigation or a global set, link translations, build a language switcher or hreflang tags, change a form, set up the sitemap, or test the registry.
- If the skill is unavailable, read `vendor/isapp/statamic-language-registry/resources/boost/skills/language-registry-development/SKILL.md` before you make changes.
