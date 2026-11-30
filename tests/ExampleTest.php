<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_is_a_dedicated_test_database(): void
    {
        $this->assertSame('rmarchiv_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame('rmarchiv_test', config('database.connections.mysql.username'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
    }

    public function test_core_routes_are_registered(): void
    {
        foreach (['home', 'games.index', 'games.show', 'board.show', 'resources', 'oidc.redirect'] as $name) {
            $this->assertTrue(Route::has($name), 'Missing route: '.$name);
        }
    }

    public function test_guest_cannot_open_private_savegame_manager(): void
    {
        $this->get('/savegames/manager')->assertRedirect(route('login'));
    }
}
