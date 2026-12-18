<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\View;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;

/**
 * `share_globals` gives every view the global set of its language:
 * docs/specs/language-registry.md, FR-5.
 */
class ShareGlobalsTest extends TestCase
{
    use BuildsLanguageContent;

    public static function settings(): array
    {
        return [...parent::settings(), 'share_globals' => [
            ['variable' => 'settings', 'global' => 'site_settings'],
            ['variable' => 'shared_by_the_app', 'global' => 'site_settings'],
        ]];
    }

    public function test_a_variable_that_the_view_already_has_keeps_its_value(): void
    {
        $this->buildSite();

        $this->assertSame('own value', trim(view('shared-value', ['shared_by_the_app' => 'own value'])->render()));
    }

    public function test_a_name_that_the_application_shares_keeps_its_value(): void
    {
        $this->buildSite();
        View::share('shared_by_the_app', 'app value');

        $this->assertSame('app value', trim(view('shared-value')->render()));
    }

    public function test_pages_show_the_global_value_of_their_language(): void
    {
        $this->buildSite();

        $this->get('/contacts')->assertOk()->assertSee('<p class="address">м. Харків</p>', false);
        $this->get('/ru/contacts')->assertOk()->assertSee('<p class="address">г. Харьков</p>', false);
    }
}
