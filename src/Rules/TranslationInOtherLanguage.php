<?php

namespace Isapp\LanguageRegistry\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Translations;
use Statamic\Facades\Entry;

/**
 * Blocks a `translation` link to the entry itself or to an entry in the same language.
 *
 * Used by the fieldset `language-registry::translation` as
 * `new \Isapp\LanguageRegistry\Rules\TranslationInOtherLanguage({collection}, {id})`. Statamic fills the
 * placeholders on a CP save; `{id}` is null on create. The picker already offers only
 * the collections the blueprint lists. A default `pages` blueprint may also list `pages`
 * for another language's home (the `/ru` entry). This rule closes that gap.
 *
 * Statamic builds the rule with `new` and the placeholder values, not with the
 * container, so it takes Handles and Translations from the container itself.
 */
class TranslationInOtherLanguage implements ValidationRule
{
    public function __construct(
        private readonly ?string $collection = null,
        private readonly ?string $id = null,
    ) {}

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) Laravel's ValidationRule fixes the signature.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $targetId = is_array($value) ? ($value[0] ?? null) : $value;

        if (! is_string($targetId) || $targetId === '') {
            return;
        }

        $error = $this->error($targetId);

        if ($error !== null) {
            $fail(__($error));
        }
    }

    /**
     * The message key for a link to this target, or null when the link is allowed.
     */
    private function error(string $targetId): ?string
    {
        $translations = app(Translations::class);
        $target = Entry::find($targetId);
        $theirs = $target !== null ? $translations->of($target) : null;

        if ($target !== null && $theirs === null) {
            return 'language-registry::validation.translation_needs_language';
        }

        $own = $this->ownLanguage($translations);

        return $targetId === $this->id || ($own !== null && $own === $theirs)
            ? 'language-registry::validation.translation_in_other_language'
            : null;
    }

    /**
     * The language of the entry that is saved: of the entry itself, or of its
     * collection on create.
     */
    private function ownLanguage(Translations $translations): ?string
    {
        $self = $this->id !== null ? Entry::find($this->id) : null;

        return $self !== null ? $translations->of($self) : app(Handles::class)->collectionLanguage((string) $this->collection);
    }
}
