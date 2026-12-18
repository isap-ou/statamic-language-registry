<?php

namespace Isapp\LanguageRegistry\Support;

/**
 * The route of a twin collection: the route of its base under the language prefix.
 *
 * @see docs/specs/language-registry.md (FR-12)
 */
class TwinRoutes
{
    /**
     * The route of the base under the language prefix. A nested route starts with the
     * URI of the parent, which already holds the prefix, so `{parent_uri}` becomes the
     * prefix only for a page without a parent: `{parent_uri}/{slug}` becomes
     * `{{ parent_uri ?: 'ru' }}/{{ slug }}` (`/ru` for the root, `/ru/about/team` below).
     * `{mount}` works the same way: a twin mount page already holds the prefix; without
     * one, the prefix and the mount URI of the base stand in (`{{ mount ?: 'ru/blog' }}`).
     * A variable in `{x}` or `{{ x }}` becomes `{{ x }}`; other Antlers stays as it is.
     *
     * @param  string  $mount  the URI of the mount page of the base, if any
     */
    public function prefixed(string $route, string $prefix, string $mount = ''): string
    {
        $prefix = trim($prefix, '/');
        $fallbacks = collect(['parent_uri' => $prefix, 'mount' => trim($prefix.'/'.trim($mount, '/'), '/')]);

        if (! preg_match('/{\s*(parent_uri|mount)\s*}/', $route)) {
            return $prefix.'/'.ltrim($route, '/');
        }

        return (string) preg_replace_callback(
            '/{({)?\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*(?(1)})}/',
            fn (array $match): string => $fallbacks->has($match[2]) ? "{{ {$match[2]} ?: '{$fallbacks->get($match[2])}' }}" : '{{ '.$match[2].' }}',
            $route,
        );
    }
}
