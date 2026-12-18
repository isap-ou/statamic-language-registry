<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Isapp\LanguageRegistry\Http\Middleware\SetLanguage;
use Isapp\LanguageRegistry\Http\Middleware\SetLanguageInWebGroup;
use Isapp\LanguageRegistry\Languages;
use Isapp\LanguageRegistry\Tests\Concerns\BuildsLanguageContent;
use Isapp\LanguageRegistry\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Statamic\Http\Middleware\Localize;
use Statamic\StaticCaching\Middleware\Cache;
use Statamic\StaticCaching\NoCache\Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * The request language comes from the path; a form POST and the nocache request may name it:
 * docs/specs/language-registry.md, FR-2.
 */
class SetLanguageTest extends TestCase
{
    use BuildsLanguageContent;

    /**
     * @return array<string, array{string, string}>
     */
    public static function paths(): array
    {
        return [
            'home' => ['/', 'uk'],
            'uk page' => ['/contacts', 'uk'],
            'ru home' => ['/ru', 'ru'],
            'ru page' => ['/ru/contacts', 'ru'],
            'prefix lookalike' => ['/rux', 'uk'],
        ];
    }

    #[DataProvider('paths')]
    public function test_the_path_sets_the_language_and_the_locale(string $path, string $language): void
    {
        $this->runMiddleware(Request::create($path));

        $this->assertSame($language, app(Languages::class)->current());
        $this->assertSame($language, app()->getLocale());
    }

    public function test_a_form_post_takes_the_language_field(): void
    {
        $this->runMiddleware(Request::create('/!/forms/callback', 'POST', ['language' => 'ru']));

        $this->assertSame('ru', app(Languages::class)->current());
        $this->assertSame('ru', app()->getLocale());
    }

    public function test_an_unknown_posted_language_is_ignored(): void
    {
        $this->runMiddleware(Request::create('/!/forms/callback', 'POST', ['language' => 'de']));

        $this->assertSame('uk', app(Languages::class)->current());
    }

    public function test_a_get_parameter_does_not_change_the_language(): void
    {
        $this->runMiddleware(Request::create('/contacts', 'GET', ['language' => 'ru']));

        $this->assertSame('uk', app(Languages::class)->current());
    }

    /**
     * @return array<string, array{string, string, class-string}>
     */
    public static function middlewareGroups(): array
    {
        return [
            'statamic.web' => ['statamic_web', 'statamic.web', SetLanguage::class],
            'web' => ['web', 'web', SetLanguageInWebGroup::class],
        ];
    }

    #[DataProvider('middlewareGroups')]
    public function test_a_toggle_turns_its_middleware_off_on_the_next_request(string $key, string $group, string $middleware): void
    {
        $languageOf = function (string $path) use ($middleware): string {
            $this->app->make(Languages::class)->setCurrent('uk');
            $this->app->make($middleware)->handle(Request::create($path), fn (): Response => new Response);

            return $this->app->make(Languages::class)->current();
        };

        $this->changeSettings([$key => false]);
        $this->assertContains($middleware, app(Router::class)->getMiddlewareGroups()[$group]);
        $this->assertSame('uk', $languageOf('/ru/contacts'));

        $this->changeSettings([$key => true]);
        $this->assertSame('ru', $languageOf('/ru/contacts'));
    }

    public function test_the_app_locale_comes_from_the_locale_setting(): void
    {
        $this->changeSettings(['languages' => [
            static::settings()['languages'][0],
            ['key' => 'ru', 'prefix' => 'ru', 'locale' => 'ru_UA'],
        ]]);

        $this->app->make(SetLanguage::class)->handle(Request::create('/ru/contacts'), fn (): Response => new Response);

        $this->assertSame('ru_UA', $this->app->getLocale());
    }

    public function test_it_runs_right_after_localize_and_before_the_static_cache(): void
    {
        $group = app(Router::class)->getMiddlewareGroups()['statamic.web'];
        $position = array_search(SetLanguage::class, $group, true);

        $this->assertSame(array_search(Localize::class, $group, true) + 1, $position);
        $this->assertLessThan(array_search(Cache::class, $group, true), $position);
        $this->assertCount(1, array_keys($group, SetLanguage::class, true));
    }

    public function test_it_runs_last_in_the_web_group(): void
    {
        $group = app(Router::class)->getMiddlewareGroups()['web'];

        $this->assertSame(SetLanguageInWebGroup::class, end($group));
    }

    public function test_the_nocache_request_takes_the_language_of_its_url(): void
    {
        $session = new class('/') extends Session
        {
            /** @var array{string, string}|null */
            public ?array $seen = null;

            public function restore()
            {
                $this->seen = [app(Languages::class)->current(), app()->getLocale()];

                return parent::restore();
            }
        };
        $this->app->instance(Session::class, $session);

        $this->post('/!/nocache', ['url' => 'http://localhost/ru/contacts'])->assertOk();

        $this->assertSame(['ru', 'ru'], $session->seen);
    }

    public function test_pages_render_in_their_language(): void
    {
        $this->buildSite();

        $this->get('/')->assertOk()->assertSee('<html lang="uk">', false);
        $this->get('/ru')->assertOk()->assertSee('<html lang="ru">', false);
    }

    private function runMiddleware(Request $request): void
    {
        app(SetLanguage::class)->handle($request, fn () => new Response);
    }
}
