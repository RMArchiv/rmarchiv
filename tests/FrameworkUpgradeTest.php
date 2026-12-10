<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\Support\ArchiveFixtures;

final class FrameworkUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_session_serialization_and_maintenance_middleware_are_explicit(): void
    {
        $this->assertSame('php',config('session.serialization'));
        $middleware = app(\Illuminate\Contracts\Http\Kernel::class)->getGlobalMiddleware();
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class,$middleware);
        $this->assertNotContains(\Illuminate\Foundation\Http\Middleware\CheckForMaintenanceMode::class,$middleware);
    }

    public function test_persistent_cache_rejects_object_rehydration_and_retains_role_permissions(): void
    {
        $this->assertFalse(config('cache.serializable_classes'));
        $this->assertSame('laravel', config('cache.prefix'));

        // Use a dedicated file store: the usual array store does not exercise
        // serialization and must not hide a persistent-cache incompatibility.
        $path = sys_get_temp_dir().'/rm-framework-cache-'.bin2hex(random_bytes(12));
        config([
            'cache.default' => 'framework-fixture',
            'cache.stores.framework-fixture' => ['driver' => 'file', 'path' => $path],
            'laratrust.cache.enabled' => true,
        ]);
        $cache = Cache::store('framework-fixture');
        try {
            $record = ['enabled' => true, 'ids' => [1, 2], 'label' => 'fixture'];
            $this->assertTrue($cache->put('array-fixture', $record, 60));
            $this->assertSame($record, $cache->get('array-fixture'));
            $this->assertTrue($cache->put('object-fixture', (object) $record, 60));
            $this->assertNotInstanceOf(\stdClass::class, $cache->get('object-fixture'));

            $owner = ArchiveFixtures::account('framework-cache-owner', 'owner');
            $member = ArchiveFixtures::account('framework-cache-member');
            $role = DB::table('user_roles')->where('name', 'owner')->value('id');
            $permission = DB::table('user_permissions')->insertGetId(['name' => 'framework-cache-fixture']);
            DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);

            // Cold and warm cache checks with fresh model instances.
            for ($i = 0; $i < 2; $i++) {
                $this->assertTrue($owner->fresh()->hasRole('owner'));
                $this->assertTrue($owner->fresh()->hasPermission('framework-cache-fixture'));
                $this->assertFalse($member->fresh()->hasRole('owner'));
                $this->assertFalse($member->fresh()->hasPermission('framework-cache-fixture'));
            }
            $this->assertIsArray($cache->get('laratrust_roles_for_users_'.$owner->id));
            $this->assertIsArray($cache->get('laratrust_permissions_for_users_'.$owner->id));
            $this->assertIsArray($cache->get('laratrust_permissions_for_role_'.$role));
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_existing_password_hash_still_authenticates_web_user(): void
    {
        $user = ArchiveFixtures::account('framework-login');
        $originalHash = $user->password;
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'fixture-password-not-for-deployment',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($originalHash, DB::table('users')->where('id', $user->id)->value('password'));
    }

    public function test_markdown_and_breadcrumbs_remain_available(): void
    {
        $this->assertStringContainsString('<strong>Fixture</strong>', (string) \Markdown::convert('**Fixture**'));
        $breadcrumbs = \Breadcrumbs::generate('games');
        $this->assertGreaterThanOrEqual(2, $breadcrumbs->count());
    }

    public function test_game_catalog_sorting_remains_available(): void
    {
        $owner = ArchiveFixtures::account('framework-sort');
        ArchiveFixtures::game($owner);
        $this->get('/games/index/title/asc')->assertOk()->assertSee('Synthetic Public Game');
    }
}
