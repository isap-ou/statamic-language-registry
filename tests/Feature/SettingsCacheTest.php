<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Illuminate\Support\Facades\File;
use Isapp\LanguageRegistry\Registry;
use Isapp\LanguageRegistry\Tests\TestCase;
use Statamic\Addons\FileSettingsRepository;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\Addon;
use Statamic\Facades\YAML;

/**
 * The raw settings are cached; a save, a changed settings file and forget() renew them:
 * docs/specs/language-registry.md, FR-1.
 */
class SettingsCacheTest extends TestCase
{
    public function test_a_second_read_comes_from_the_cache(): void
    {
        $registry = $this->app->make(Registry::class);
        $this->assertSame('Русский', $registry->settings()->languages->get('ru')->name);

        $this->storeWithoutEvents(['languages' => $this->languagesWithRuName('Russian')]);
        $this->assertSame('Русский', $registry->settings()->languages->get('ru')->name);

        $registry->forget();
        $this->assertSame('Russian', $registry->settings()->languages->get('ru')->name);
    }

    public function test_a_save_of_the_settings_gives_the_new_values(): void
    {
        $registry = $this->app->make(Registry::class);
        $registry->settings();

        Addon::get($this->addonId())->settings()->set([...static::settings(), 'languages' => $this->languagesWithRuName('Russian')])->save();

        $this->assertSame('Russian', $registry->settings()->languages->get('ru')->name);
    }

    public function test_a_changed_settings_file_gives_the_new_values(): void
    {
        $this->app->instance(SettingsRepository::class, new FileSettingsRepository);
        $this->app->forgetInstance(Registry::class);
        $registry = $this->app->make(Registry::class);
        $path = resource_path('addons/'.Addon::get($this->addonId())->slug().'.yaml');
        $existed = File::exists($path);
        $this->assertFalse($existed, "The test would overwrite {$path}.");

        try {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, YAML::dump(static::settings()));
            touch($path, time() - 10);
            $this->assertSame('Русский', $registry->settings()->languages->get('ru')->name);

            File::put($path, YAML::dump([...static::settings(), 'languages' => $this->languagesWithRuName('Russian')]));
            touch($path, time());
            clearstatcache();

            $this->assertSame('Russian', $registry->settings()->languages->get('ru')->name);
        } finally {
            File::delete($path);
        }
    }

    /**
     * Writes settings into the memory repository without the settings page and its events.
     *
     * @param  array<string, mixed>  $changes
     */
    private function storeWithoutEvents(array $changes): void
    {
        $repository = $this->app->make(SettingsRepository::class);
        $repository->stored[$this->addonId()] = [...static::settings(), ...$changes];
    }

    /**
     * @return list<array<string, string>>
     */
    private function languagesWithRuName(string $name): array
    {
        $languages = static::settings()['languages'];
        $languages[1]['name'] = $name;

        return $languages;
    }
}
