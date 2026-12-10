<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Facades\Artisan;

final class RouteInventoryTest extends TestCase
{
    public function test_api_route_command_retains_its_name_and_dingo_filters(): void
    {
        $this->assertSame(0, Artisan::call('api:routes', [
            '--json' => true, '--path' => 'api/v3/games', '--sort' => 'uri',
        ]));
        $routes = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertGreaterThan(1, count($routes));
        $uris = array_column($routes, 'uri');
        $this->assertContains('api/v3/games', $uris);
        $this->assertContains('api/v3/games/search', $uris);
        foreach ($routes as $route) {
            $this->assertStringContainsString('api/v3/games', $route['uri']);
            $this->assertArrayHasKey('protected', $route);
            $this->assertArrayHasKey('versions', $route);
            $this->assertArrayHasKey('scopes', $route);
        }
        $this->assertSame(0, Artisan::call('api:routes', [
            '--json' => true, '--path' => 'api/v3/games', '--sort' => 'uri', '--reverse' => true,
        ]));
        $reversed = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_reverse($uris), array_column($reversed, 'uri'));

        $this->assertSame(0, Artisan::call('api:routes', [
            '--json' => true, '--path' => 'api/v3/games', '--unprotected' => true, '--short' => true,
        ]));
        $short = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($short);
        foreach ($short as $route) {
            $this->assertArrayHasKey('versions', $route);
            $this->assertArrayNotHasKey('action', $route);
        }
    }

    public function test_access_matrix_matches_registered_web_and_api_routes(): void
    {
        $document = file(base_path('docs/project/ACCESS-MATRIX.md'), FILE_IGNORE_NEW_LINES);
        $expected = [];
        foreach ($document as $line) {
            if (preg_match('/^\| (.+?) \| \x60([^\x60]+)\x60 \| \x60([^\x60]+)\x60 \|/', $line, $match)) {
                $expected[] = str_replace('\|', '|', $match[1]).' '.$match[2].' '.$match[3];
            }
        }

        $actual = [];
        foreach (['route:list', 'api:routes'] as $command) {
            $this->assertSame(0, Artisan::call($command, ['--json' => true]));
            $routes = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
            foreach ($routes as $route) {
                $action = $route['action'];
                $action = preg_replace('/^App\\\\Http\\\\Controllers\\\\/', '', $action);
                $actual[] = $route['method'].' '.$route['uri'].' '.$action;
            }
        }
        sort($expected);
        sort($actual);
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $actual, 'Update the access matrix for every route or method change.');
    }
}
