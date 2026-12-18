<?php

namespace Isapp\LanguageRegistry\Http\Middleware;

/**
 * SetLanguage for the routes of the `web` group that do not run `statamic.web`:
 * Statamic's form route (/!/forms/{form}) and the application's own routes.
 *
 * It is a separate class on purpose. Statamic pages run `web` and then `statamic.web`,
 * and Laravel drops a repeated middleware class. With one class in both groups, the
 * copy in `web` would run before Statamic's Localize, and Localize would then reset
 * the locale to the site's locale.
 *
 * It does nothing when the `web` toggle is off.
 */
class SetLanguageInWebGroup extends SetLanguage
{
    /**
     * The `web` toggle of the settings page, read on each request.
     */
    protected function isEnabled(): bool
    {
        return $this->languages->settings()->web;
    }
}
