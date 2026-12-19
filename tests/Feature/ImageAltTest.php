<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Isapp\LanguageRegistry\Facades\ImageAlt as ImageAltFacade;
use Isapp\LanguageRegistry\ImageAlt;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Events\AssetContainerBlueprintFound;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as BlueprintObject;
use Statamic\Fields\Field;
use Statamic\Fields\Value;

/**
 * The alt text of an image per language: docs/specs/language-registry.md, FR-18.
 */
class ImageAltTest extends TestCase
{
    public function test_an_asset_blueprint_gets_an_alt_field_per_other_language(): void
    {
        $blueprint = AssetContainer::make('images')->blueprint();
        $field = $blueprint->field('alt_ru');

        $this->assertNotNull($field);
        $this->assertSame('text', $field->type());
        $this->assertStringContainsString('Русский', (string) $field->display());
        $this->assertSame(['alt', 'alt_ru'], $blueprint->fields()->all()->keys()->all());
    }

    public function test_three_languages_give_two_alt_fields(): void
    {
        $this->changeSettings(['languages' => [...static::settings()['languages'], ['key' => 'pt-br', 'name' => 'Português', 'prefix' => 'pt']]]);

        $this->assertSame(['alt', 'alt_ru', 'alt_pt_br'], $this->fieldsAfterEvent($this->blueprintWith(['alt'])));
    }

    public function test_the_toggle_turns_the_fields_off(): void
    {
        $this->changeSettings(['asset_alt' => false]);

        $this->assertSame(['alt'], $this->fieldsAfterEvent($this->blueprintWith(['alt'])));
    }

    public function test_a_blueprint_without_alt_gets_nothing(): void
    {
        $this->assertSame(['caption'], $this->fieldsAfterEvent($this->blueprintWith(['caption'])));
    }

    public function test_an_alt_field_of_the_blueprint_stays(): void
    {
        $blueprint = $this->blueprintWith(['alt', 'alt_ru']);

        $this->assertSame(['alt', 'alt_ru'], $this->fieldsAfterEvent($blueprint));
        $this->assertSame('Alt RU', $blueprint->field('alt_ru')->display());
    }

    public function test_the_default_language_reads_alt_and_another_language_its_own_field(): void
    {
        $asset = $this->asset('lawyer.jpg', ['alt' => ' Адвокат ', 'alt_ru' => ' Адвокат RU ']);

        $this->assertSame('Адвокат', $this->imageAlt()->for($asset, 'fallback'));

        $this->setLanguage('ru');

        $this->assertSame('Адвокат RU', $this->imageAlt()->for($asset, 'fallback'));
        $this->assertSame('Адвокат', $this->imageAlt()->for($asset, 'fallback', 'uk'));
    }

    public function test_an_empty_alt_gives_the_trimmed_fallback_and_never_another_language(): void
    {
        $asset = $this->asset('hero.jpg', ['alt' => 'Головна', 'alt_ru' => '   ']);
        $this->setLanguage('ru');

        $this->assertSame('Главная страница', $this->imageAlt()->for($asset, '  Главная страница  '));
        $this->assertSame('', $this->imageAlt()->for($asset));
    }

    public function test_a_missing_asset_and_null_give_the_fallback(): void
    {
        $this->asset('lawyer.jpg', ['alt' => 'Адвокат']);

        $this->assertSame('Текст', $this->imageAlt()->for('images::missing.jpg', ' Текст '));
        $this->assertSame('Текст', $this->imageAlt()->for(null, 'Текст'));
        $this->assertSame('Текст', $this->imageAlt()->for('', 'Текст'));
        $this->assertSame('Текст', $this->imageAlt()->for(['lawyer.jpg'], 'Текст'));
    }

    public function test_an_id_a_value_a_collection_and_the_facade_give_the_alt(): void
    {
        $asset = $this->asset('lawyer.jpg', ['alt' => 'Адвокат']);

        $this->assertSame('Адвокат', $this->imageAlt()->for('images::lawyer.jpg', 'fallback'));
        $this->assertSame('Адвокат', $this->imageAlt()->for(new Value($asset), 'fallback'));
        $this->assertSame('Адвокат', $this->imageAlt()->for(collect([$asset]), 'fallback'));
        $this->assertSame('Адвокат', $this->imageAlt()->for(AssetContainer::find('images')->queryAssets()->where('path', 'lawyer.jpg'), 'fallback'));
        $this->assertSame('Адвокат', ImageAltFacade::for($asset, 'fallback'));
        $this->assertSame('alt_ru', ImageAltFacade::field('ru'));
    }

    public function test_the_blueprint_of_an_asset_gets_the_fields(): void
    {
        $asset = $this->asset('lawyer.jpg', ['alt' => 'Адвокат']);

        $this->assertTrue($asset->blueprint()->hasField('alt_ru'));
    }

    public function test_the_value_of_an_assets_field_gives_the_alt(): void
    {
        $this->asset('lawyer.jpg', ['alt' => 'Адвокат']);
        $one = (new Field('image', ['type' => 'assets', 'container' => 'images', 'max_files' => 1]))->fieldtype();
        $many = (new Field('images', ['type' => 'assets', 'container' => 'images']))->fieldtype();

        $this->assertSame('Адвокат', $this->imageAlt()->for(new Value('lawyer.jpg', 'image', $one), 'fallback'));
        $this->assertSame('Адвокат', $this->imageAlt()->for(new Value(['lawyer.jpg'], 'images', $many), 'fallback'));
        $this->assertSame('fallback', $this->imageAlt()->for(new Value(null, 'image', $one), 'fallback'));
    }

    public function test_a_numeric_alt_is_text(): void
    {
        $asset = $this->asset('year.jpg', ['alt' => 2024]);

        $this->assertSame('2024', $this->imageAlt()->for($asset, 'fallback'));
    }

    /**
     * An asset of the `images` container on a fake disk, with its data saved.
     *
     * @param  array<string, mixed>  $data
     */
    private function asset(string $path, array $data): AssetContract
    {
        Storage::fake('images');
        Storage::disk('images')->put($path, 'image');

        if (AssetContainer::find('images') === null) {
            AssetContainer::make('images')->disk('images')->save();
        }

        $asset = Asset::make()->container('images')->path($path)->data($data);
        $asset->save();

        return $asset;
    }

    private function setLanguage(string $language): void
    {
        $this->app->make(Languages::class)->setCurrent($language);
    }

    private function imageAlt(): ImageAlt
    {
        return $this->app->make(ImageAlt::class);
    }

    /**
     * An asset blueprint with text fields; `alt_ru` gets the display `Alt RU`.
     *
     * @param  list<string>  $handles
     */
    private function blueprintWith(array $handles): BlueprintObject
    {
        $fields = collect($handles)
            ->map(fn (string $handle): array => ['handle' => $handle, 'field' => ['type' => 'text', 'display' => $handle === 'alt_ru' ? 'Alt RU' : $handle]])
            ->all();

        return Blueprint::make('images')->setNamespace('assets')->setContents(['fields' => $fields]);
    }

    /**
     * Fires AssetContainerBlueprintFound and gives the field handles after the listener ran.
     *
     * @return list<string>
     */
    private function fieldsAfterEvent(BlueprintObject $blueprint): array
    {
        event(new AssetContainerBlueprintFound($blueprint));

        return $blueprint->fields()->all()->keys()->all();
    }
}
