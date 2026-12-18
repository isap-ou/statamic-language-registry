<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Enums\ChangeFrequency;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Facades\Addon;
use Statamic\Facades\Fieldset;

/**
 * The addon boots in Statamic: docs/specs/language-registry.md, FR-1.
 */
class AddonTest extends TestCase
{
    public function test_statamic_knows_the_addon(): void
    {
        $this->assertNotNull(Addon::get('isapp/statamic-language-registry'));
    }

    public function test_the_registry_comes_from_the_addon_settings(): void
    {
        $languages = app(Languages::class);

        $this->assertSame('uk', $languages->default());
        $this->assertTrue($languages->settings()->statamicWeb);
        $this->assertTrue($languages->settings()->web);
        $this->assertSame(ChangeFrequency::Monthly, $languages->settings()->sitemapChangefreq);
    }

    public function test_the_translation_fieldset_is_registered_and_not_duplicated(): void
    {
        $field = Fieldset::find('language-registry::translation')->field('translation');

        $this->assertSame('entries', $field->type());
        $this->assertFalse($field->shouldBeDuplicated());
    }
}
