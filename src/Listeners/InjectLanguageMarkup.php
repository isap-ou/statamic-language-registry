<?php

namespace Isapp\LanguageRegistry\Listeners;

use Isapp\LanguageRegistry\Data\AlternateData;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry;
use Statamic\Events\ResponseCreated;

/**
 * Adds the language markup to a Statamic page, so no template needs an edit:
 * - `inject_head`: `lang` on `<html>`, the hreflang alternates and `og:locale` in `<head>`;
 * - `inject_form_language`: a hidden `language` input in each form that posts to a
 *   Statamic form route (`/!/forms/…`), so SetLanguage gives the validation messages
 *   in the language of the page.
 *
 * Each part that the page already has stays as it is. Statamic fires the event inside
 * the route, so the static cache stores the changed page. A form that a nocache region
 * renders does not get the input.
 *
 * @see docs/specs/language-registry.md (FR-14)
 */
class InjectLanguageMarkup
{
    public function __construct(
        private readonly Languages $languages,
        private readonly Translations $translations,
    ) {}

    public function handle(ResponseCreated $event): void
    {
        $response = $event->response;
        $html = $response->getContent();

        if (! is_string($html) || ! $this->isHtml($response->headers->get('Content-Type'), $html)) {
            return;
        }

        $changed = $html;
        $settings = $this->languages->settings();

        if ($settings->injectHead) {
            $changed = $this->injectHead($changed, $event->data instanceof Entry ? $event->data : null);
        }

        if ($settings->injectFormLanguage) {
            $changed = $this->injectFormLanguage($changed);
        }

        if ($changed !== $html) {
            $response->setContent($changed);
        }
    }

    private function isHtml(?string $contentType, string $html): bool
    {
        return $contentType !== null ? str_contains($contentType, 'text/html') : stripos($html, '<html') !== false;
    }

    private function injectHead(string $html, ?Entry $entry): string
    {
        $html = (string) preg_replace_callback('/<html\b([^>]*)>/i', function (array $match): string {
            if (preg_match('/\slang\s*=/i', $match[1])) {
                return $match[0];
            }

            return '<html lang="'.$this->escape($this->languages->language()->hreflang ?? '').'"'.$match[1].'>';
        }, $html, 1);

        if (! preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $html, $head)) {
            return $html;
        }

        $tags = collect();

        if ($entry !== null && ! preg_match('/<link\b[^>]*\bhreflang\s*=/i', $head[1])) {
            $tags = $this->translations->alternates($entry)->map(
                fn (AlternateData $alternate): string => '<link rel="alternate" hreflang="'.$this->escape($alternate->hreflang).'" href="'.$this->escape($alternate->url).'">',
            );
        }

        $ogLocale = $this->languages->language()->og ?? '';

        if ($ogLocale !== '' && ! preg_match('/og:locale["\']/i', $head[1])) {
            $tags->push('<meta property="og:locale" content="'.$this->escape($ogLocale).'">');
        }

        if ($tags->isEmpty()) {
            return $html;
        }

        return (string) preg_replace('/<\/head>/i', $tags->implode("\n")."\n</head>", $html, 1);
    }

    private function injectFormLanguage(string $html): string
    {
        $route = '/'.trim((string) config('statamic.routes.action', '!'), '/').'/forms/';
        $input = '<input type="hidden" name="language" value="'.$this->escape($this->languages->current()).'">';

        return (string) preg_replace_callback('/(<form\b[^>]*>)(.*?)(<\/form>)/is', function (array $match) use ($route, $input): string {
            $action = preg_match('/\saction\s*=\s*["\']([^"\']*)["\']/i', $match[1], $found) ? $found[1] : '';

            if (! str_contains($action, $route) || preg_match('/\sname\s*=\s*["\']language["\']/i', $match[2])) {
                return $match[0];
            }

            return $match[1].$input.$match[2].$match[3];
        }, $html);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5);
    }
}
