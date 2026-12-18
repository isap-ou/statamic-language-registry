<?php

namespace Isapp\LanguageRegistry\Tests\Feature;

use Isapp\LanguageRegistry\Support\TwinRoutes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The route of a twin collection: docs/specs/language-registry.md, FR-12.
 */
class TwinRoutesTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2?: string}>
     */
    public static function routes(): array
    {
        return [
            'a flat route' => ['cases/{slug}', 'ru/cases/{slug}'],
            'a nested route' => ['{parent_uri}/{slug}', "{{ parent_uri ?: 'ru' }}/{{ slug }}"],
            'a nested Antlers route' => ['{{ parent_uri }}/{{ slug }}', "{{ parent_uri ?: 'ru' }}/{{ slug }}"],
            'other Antlers stays' => ['{parent_uri}/{{ slug | lower }}', "{{ parent_uri ?: 'ru' }}/{{ slug | lower }}"],
            'a mounted route' => ['{mount}/{slug}', "{{ mount ?: 'ru/blog' }}/{{ slug }}", '/blog'],
            'a mount route without a mount' => ['{mount}/{slug}', "{{ mount ?: 'ru' }}/{{ slug }}"],
        ];
    }

    #[DataProvider('routes')]
    public function test_the_twin_route_gets_the_language_prefix(string $route, string $twin, string $mount = ''): void
    {
        $this->assertSame($twin, (new TwinRoutes)->prefixed($route, '/ru/', $mount));
    }
}
