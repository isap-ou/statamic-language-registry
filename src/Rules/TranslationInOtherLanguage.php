<?php

namespace Isapp\LanguageRegistry\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Support\LinkChanges;
use Isapp\LanguageRegistry\Translations;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use Statamic\Facades\User;

/**
 * Blocks a `translation` link to the entry itself, to an entry in the same language
 * and to an entry without a language. With a current user, it also blocks a save that
 * changes the link of another entry (the target, the old partner of the target, an
 * old partner of this entry: Support\LinkChanges) that the user may not edit. A save
 * without a user (code, import) is trusted.
 *
 * The rule is implicit, so it also runs for a cleared field: Statamic adds `nullable`,
 * which skips other rules for null, and a cleared link frees the old partner.
 *
 * Used by the fieldset `language-registry::translation` as
 * `new \Isapp\LanguageRegistry\Rules\TranslationInOtherLanguage({collection}, {id})`. Statamic fills the
 * placeholders on a CP save; `{id}` is null on create. The picker already offers only
 * the collections the blueprint lists. A default `pages` blueprint may also list `pages`
 * for another language's home (the `/ru` entry). This rule closes that gap.
 *
 * Statamic builds the rule with `new` and the placeholder values, not with the
 * container, so it takes Handles, Translations and LinkChanges from the container itself.
 */
class TranslationInOtherLanguage implements ValidationRule
{
    /**
     * Read by Laravel's InvokableValidationRule::make(): the rule runs for an empty value too.
     */
    public bool $implicit = true;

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
        $targetId = is_string($targetId) && $targetId !== '' ? $targetId : null;
        $error = $targetId === null ? null : $this->error($targetId);

        if ($error !== null) {
            $fail(__($error));

            return;
        }

        $denied = $this->deniedEntry($targetId);

        if ($denied !== null) {
            $fail(__('language-registry::validation.translation_needs_edit_right', ['title' => $denied->get('title') ?? $denied->id()]));
        }
    }

    /**
     * The first entry that this save changes and the current user may not edit, or null.
     */
    private function deniedEntry(?string $targetId): ?EntryContract
    {
        $user = User::current();

        if ($user === null) {
            return null;
        }

        $target = $targetId === null ? null : Entry::find($targetId);

        return app(LinkChanges::class)
            ->changedBy($this->id, $target)
            ->first(fn (EntryContract $entry): bool => ! $user->can('edit', $entry));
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
