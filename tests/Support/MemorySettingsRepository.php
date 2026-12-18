<?php

namespace Isapp\LanguageRegistry\Tests\Support;

use Statamic\Addons\SettingsRepository;
use Statamic\Contracts\Addons\Settings;
use Statamic\Facades\Addon;

/**
 * Keeps addon settings in memory, so a test never writes resources/addons/*.yaml.
 */
class MemorySettingsRepository extends SettingsRepository
{
    /**
     * @param  array<string, array<string, mixed>>  $stored  addon id => raw settings
     */
    public function __construct(public array $stored = []) {}

    public function find(string $addon): ?Settings
    {
        $found = Addon::get($addon);

        if ($found === null || ! array_key_exists($found->id(), $this->stored)) {
            return null;
        }

        return $this->make($found, $this->stored[$found->id()]);
    }

    public function save(Settings $settings): bool
    {
        $this->stored[$settings->addon()->id()] = $settings->raw();

        return true;
    }

    public function delete(Settings $settings): bool
    {
        unset($this->stored[$settings->addon()->id()]);

        return true;
    }
}
