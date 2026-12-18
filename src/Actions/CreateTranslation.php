<?php

namespace Isapp\LanguageRegistry\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection as Items;
use Isapp\LanguageRegistry\Handles;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Support\EntryReferences;
use Isapp\LanguageRegistry\Support\TwinPlacement;
use Isapp\LanguageRegistry\Translations;
use Statamic\Actions\Action;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;

/**
 * "Create translation": copies an entry into the twin collection of another language.
 *
 * The copy is a draft with the same data, slug, blueprint and date, and its
 * `translation` field links the original. Its `entries` fields point to the entries of
 * its language (EntryReferences); SyncTranslationLink then writes the link
 * back. In a structured twin, the copy of the root page (the home) becomes the root
 * when the twin has none; any other copy goes under the twin of its parent, or at the
 * end. It shows only for an entry of a paired collection without a link. For an entry
 * of the default language with more than one other language, the editor picks the
 * language. With one entry, the CP opens the copy.
 *
 * @see docs/specs/language-registry.md (FR-13)
 */
class CreateTranslation extends Action
{
    /**
     * @var list<Entry>
     */
    private array $created = [];

    public function __construct(
        private readonly Languages $languages,
        private readonly Handles $handles,
        private readonly Translations $translations,
        private readonly TwinPlacement $placement,
        private readonly EntryReferences $references,
    ) {
        parent::__construct();
    }

    public static function title()
    {
        return __('language-registry::actions.create_translation');
    }

    public function visibleTo($item)
    {
        return $item instanceof Entry
            && $this->handles->isRoutable($item->collectionHandle())
            && $this->translations->of($item) !== null
            && ! $this->isLinked($item);
    }

    /**
     * The user may edit the source entry (the copy links back into it) and create
     * entries in the collection of at least one language that the action offers. run()
     * checks the chosen language.
     */
    public function authorize($user, $item)
    {
        return $user->can('edit', $item)
            && $this->targetLanguages($item)->contains(fn (string $language): bool => $this->mayCreate($user, $item, $language));
    }

    /**
     * The CP picks the singular or the plural part of the text by the item count.
     */
    public function buttonText()
    {
        return __('language-registry::actions.create_translation_button');
    }

    public function confirmationText()
    {
        return __('language-registry::actions.create_translation_confirmation');
    }

    /**
     * @param  Items<int, Entry>  $items
     * @param  array<string, mixed>  $values
     */
    public function run($items, $values)
    {
        $this->created = [];
        $user = User::current();
        $copies = collect($items)
            ->reject(fn (Entry $item): bool => $this->isLinked($item))
            ->map(fn (Entry $item): array => [$item, $this->targetLanguage($item, $values['language'] ?? null)])
            ->filter(fn (array $copy): bool => $this->targetCollection(...$copy) !== null);

        // authorize() knows only the item, not the chosen language. A run without a user
        // (site code, a command) is trusted.
        if ($user !== null && $copies->contains(fn (array $copy): bool => ! $this->mayCreate($user, ...$copy))) {
            throw new AuthorizationException(__('language-registry::actions.create_translation_denied'));
        }

        $copies->each(function (array $copy): void {
            [$item, $language] = $copy;
            $this->created[] = $this->copy($item, $this->targetCollection($item, $language), $language);
        });

        return trans_choice('language-registry::actions.create_translation_done', count($this->created));
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter) Statamic's Action fixes the signature.
     */
    public function redirect($items, $values)
    {
        return count($this->created) === 1 ? $this->created[0]->editUrl() : false;
    }

    protected function fieldItems()
    {
        $choices = $this->languageChoices();

        if (count($choices) < 2) {
            return [];
        }

        return [
            'language' => [
                'type' => 'select',
                'display' => __('language-registry::fields.language'),
                'options' => $choices,
                'default' => collect($choices)->keys()->first(),
                'validate' => ['required'],
            ],
        ];
    }

    private function copy(Entry $original, CollectionContract $target, string $language): Entry
    {
        $blueprint = $target->entryBlueprint($original->blueprint()->handle()) ?? $target->entryBlueprint();
        $data = $original->data()
            ->except($original->blueprint()->fields()->all()->reject->shouldBeDuplicated()->keys())
            ->except(['translation', 'duplicated_from'])
            ->all();
        $data = [
            ...$this->references->translate($data, ($blueprint ?? $original->blueprint())->fields(), $language),
            'translation' => $original->id(),
        ];

        $copy = Entries::make()
            ->locale($original->locale())
            ->collection($target)
            ->blueprint($blueprint?->handle())
            ->published(false)
            ->data($data);

        if (User::current() !== null) {
            $copy->updateLastModified(User::current());
        }

        if ($target->requiresSlugs()) {
            $copy->slug($this->freeSlug($target, (string) $original->slug(), $original->locale()));
        }

        if ($original->hasExplicitDate()) {
            $copy->date($original->date());
        }

        $copy->save();
        $this->placement->place($original, $copy, $target, $language);

        return $copy;
    }

    private function freeSlug(CollectionContract $target, string $slug, string $site): string
    {
        $candidate = $slug;

        for ($attempt = 2; $target->queryEntries()->where('site', $site)->where('slug', $candidate)->count() > 0; $attempt++) {
            $candidate = $slug.'-'.$attempt;
        }

        return $candidate;
    }

    /**
     * A default-language entry goes to the chosen language (or the first language with a
     * twin collection); any other entry goes to the default language.
     */
    private function targetLanguage(Entry $item, ?string $chosen): string
    {
        $targets = $this->targetLanguages($item);

        return $targets->containsStrict($chosen) ? (string) $chosen : (string) $targets->first(default: $this->languages->default());
    }

    /**
     * The twin collection of the entry in a language, or null when the language has no
     * twin of that collection.
     */
    private function targetCollection(Entry $item, string $language): ?CollectionContract
    {
        $base = $this->handles->baseCollection($item->collectionHandle());
        $handle = $base === null ? null : $this->handles->collectionPairs()->get($base)?->get($language);

        if ($handle === null || $this->translations->of($item) === $language) {
            return null;
        }

        return Collection::findByHandle($handle);
    }

    /**
     * The languages the entry can be copied into: the default language for an entry
     * of another language, else every other language with a twin collection.
     *
     * @return Items<int, string>
     */
    private function targetLanguages(Entry $item): Items
    {
        $default = $this->languages->default();
        $candidates = $this->translations->of($item) === $default ? $this->languages->others($default) : [$default];

        return collect($candidates)
            ->filter(fn (string $language): bool => $this->targetCollection($item, $language) !== null)
            ->values();
    }

    private function mayCreate(mixed $user, Entry $item, string $language): bool
    {
        $target = $this->targetCollection($item, $language);

        return $target !== null && $user->can('create', [Entry::class, $target, $item->site()]);
    }

    private function isLinked(Entry $item): bool
    {
        $id = $this->translations->translationId($item);

        return $id !== null && Entries::find($id) !== null;
    }

    /**
     * The other languages that have a twin for every selected entry, when every selected
     * entry is in the default language.
     *
     * @return array<string, string>
     */
    private function languageChoices(): array
    {
        $languages = $this->languages;
        $items = collect($this->items ?? []);

        if ($items->isEmpty() || $items->contains(fn ($item): bool => ! $item instanceof Entry || ! $languages->isDefault($this->translations->of($item) ?? ''))) {
            return [];
        }

        return collect($languages->others($languages->default()))
            ->filter(fn (string $language): bool => $items->every(fn (Entry $item): bool => $this->targetCollection($item, $language) !== null))
            ->mapWithKeys(fn (string $language): array => [$language => $languages->language($language)->name ?? $language])
            ->all();
    }
}
