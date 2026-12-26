<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\Scenes;

/**
 * As telas do produto: toda rota de Route::view. A página do design system só existe no ambiente local.
 *
 * @return array<int, string>
 */
function screenRoutes(): array
{
    $names = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (array_key_exists('view', $route->defaults) && $route->getName() !== 'design-system') {
            $names[] = (string) $route->getName();
        }
    }

    return $names;
}

test('every screen route is in a list of the browser matrix, and every scene opens', function (): void {
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('as cenas do navegador só existem em SQLite');
    }
    DB::statement('PRAGMA defer_foreign_keys = ON');
    $scenes = [];
    foreach (glob(base_path('tests/e2e/screens/*.json')) ?: [] as $list) {
        foreach (json_decode((string) file_get_contents($list), true, 512, JSON_THROW_ON_ERROR) as $screen) {
            if (! str_starts_with($screen['scene'], 'http')) {
                $scenes[$screen['scene']] = true;
            }
        }
    }

    $seen = [];
    foreach (array_keys($scenes) as $scene) {
        $route = Route::getRoutes()->match(Request::create((new Scenes)->{$scene}()['path']));
        expect($route)->toBeInstanceOf(RouteDefinition::class);
        $seen[] = (string) $route->getName();
    }

    expect(array_values(array_unique($seen)))->toEqualCanonicalizing(screenRoutes());
});

test('no provisional screen is left', function (): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS)) as $view) {
        expect((string) file_get_contents((string) $view))->not->toContain('Em obra')->not->toContain('planejad');
    }
});
