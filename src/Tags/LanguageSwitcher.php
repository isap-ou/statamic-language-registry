<?php

namespace Isapp\LanguageRegistry\Tags;

use Illuminate\Support\Collection;
use Isapp\LanguageRegistry\Data\LanguageData;
use Isapp\LanguageRegistry\Data\SwitcherLanguageData;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Tags\Tags;

/**
 * `{{ language_switcher }}` (Blade: `<s:language_switcher />`).
 *
 * As a pair it loops over every language with `code`, `name`, `label`, `hreflang`,
 * `current`, `default` and `url`. The url is the page itself for the current language, else the
 * live translation of the page, else the live home of that language, else null. The
 * page comes from the `id` parameter, else from the `id` of the context.
 *
 * As a single tag it renders the view `language-registry::switcher` (override it in
 * resources/views/vendor/language-registry/switcher.blade.php).
 *
 * @see docs/specs/language-registry.md (FR-15)
 */
class LanguageSwitcher extends Tags
{
    protected static $handle = 'language_switcher';

    public function __construct(
        private readonly Languages $languages,
        private readonly Translations $translations,
    ) {}

    /**
     * The rows as arrays for an Antlers pair, else the rendered view.
     *
     * @return list<array{code: string, name: string, label: string, hreflang: string, current: bool, default: bool, url: ?string}>|string
     */
    public function index(): array|string
    {
        $rows = $this->rows();

        if ($rows->count() < 2) {
            return $this->isPair ? [] : '';
        }

        if ($this->isPair) {
            return $rows->toArray();
        }

        return view('language-registry::switcher', ['languages' => $rows])->render();
    }

    /**
     * @return Collection<int, SwitcherLanguageData>
     */
    private function rows(): Collection
    {
        $entry = $this->entry();
        $translation = $entry === null ? null : $this->translations->translationOf($entry);

        return $this->languages->settings()->languages
            ->map(fn (LanguageData $language): SwitcherLanguageData => new SwitcherLanguageData(
                code: $language->code,
                name: $language->name,
                label: $language->label,
                hreflang: $language->hreflang,
                current: $language->code === $this->languages->current(),
                default: $this->languages->isDefault($language->code),
                url: $this->url($language->code, $entry, $translation),
            ))
            ->values();
    }

    private function url(string $code, ?Entry $entry, ?Entry $translation): ?string
    {
        if ($code === $this->languages->current()) {
            return $entry?->url() ?? $this->languages->homeUri($code);
        }

        if ($translation !== null && $this->translations->of($translation) === $code) {
            return $translation->url();
        }

        return $this->translations->hasLiveHome($code) ? $this->languages->homeUri($code) : null;
    }

    private function entry(): ?Entry
    {
        $id = $this->params->get('id') ?? $this->context->get('id');
        $id = is_object($id) && method_exists($id, 'value') ? $id->value() : $id;
        $entry = is_string($id) && $id !== '' ? Entries::find($id) : null;

        return $entry instanceof Entry ? $entry : null;
    }
}
