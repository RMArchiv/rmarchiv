<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Support\Facades\Artisan;

final class RouteInventoryTest extends TestCase
{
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
