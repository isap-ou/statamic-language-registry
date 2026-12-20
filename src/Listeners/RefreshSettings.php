<?php

namespace Isapp\LanguageRegistry\Listeners;

use Illuminate\Support\Facades\Log;
use Isapp\LanguageRegistry\Registry;
use Statamic\Events\AddonSettingsSaved;
use Statamic\Facades\StaticCache;

/**
 * After the settings page of this addon is saved:
 * - forgets the cached settings (Registry), so the next request reads the saved ones;
 * - flushes the static cache. The settings change markup on every page (the language
 *   labels, the prefixes, the hreflang codes), and Statamic does not invalidate the
 *   static cache for a settings save.
 *
 * @see docs/specs/language-registry.md (FR-10)
 */
class RefreshSettings
{
    public function __construct(private readonly Registry $registry) {}

    public function handle(AddonSettingsSaved $event): void
    {
        if ($event->settings->addon()->id() !== $this->registry->addonId()) {
            return;
        }

        $this->registry->forget();
        StaticCache::flush();

        Log::info('Static cache flushed: the language registry settings were saved.');
    }
}
