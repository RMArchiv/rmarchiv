<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class HttpMutationTest extends TestCase
{
    use RefreshDatabase;

    private function enforceCsrf(): void
    {
        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_account_mutations_require_post_and_real_csrf_token(): void
    {
        $user = ArchiveFixtures::account('csrf-account');
        $this->actingAs($user)->withSession(['_token' => 'fixture-csrf-token']);
        $this->enforceCsrf();

        $setting = '/user_settings/change/disable_widget_news/1';
        $this->get($setting)->assertStatus(405);
        $this->head($setting)->assertStatus(405);
        $this->postJson($setting)->assertStatus(419);
        $this->postJson($setting, ['_token' => 'wrong'])->assertStatus(419);
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'disable_widget_news' => 0]);

        $this->get('/user_settings')->assertOk()->assertSee('action="'.url($setting).'"', false)
            ->assertSee('name="_token"', false)->assertSee('action="'.route('logout').'"', false);
        $this->post($setting, ['_token' => 'fixture-csrf-token'])->assertRedirect(route('user-settings'));
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'disable_widget_news' => 1]);

        $this->get('/logout')->assertStatus(405);
        $this->head('/logout')->assertStatus(405);
        $this->assertAuthenticatedAs($user);
        $this->postJson('/logout')->assertStatus(419);
        $this->assertAuthenticatedAs($user);
        $this->post('/logout', ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertGuest();
    }

    public function test_list_actions_require_post_csrf_and_owner(): void
    {
        $owner = ArchiveFixtures::account('csrf-list-owner');
        $other = ArchiveFixtures::account('csrf-list-other');
        $game = ArchiveFixtures::game($owner);
        $list = DB::table('user_lists')->insertGetId([
            'user_id' => $owner->id, 'title' => 'Fixture <list>', 'desc_md' => '', 'desc_html' => '',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $add = '/lists/'.$list.'/add_game/'.$game['game'];
        $remove = '/lists/'.$list.'/delete/game/'.$game['game'];
        $delete = '/lists/delete/'.$list;

        $this->enforceCsrf();
        $this->actingAs($owner)->withSession(['_token' => 'fixture-csrf-token']);
        $this->get('/games/'.$game['game'])->assertOk()
            ->assertSee('action="'.url($add).'"', false)->assertSee('Fixture &lt;list&gt;', false);
        foreach ([$add, $remove, $delete] as $path) {
            $this->get($path)->assertStatus(405);
            $this->head($path)->assertStatus(405);
            $this->postJson($path)->assertStatus(419);
        }
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
        $this->assertDatabaseHas('user_lists', ['id' => $list]);

        $this->post($add, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseHas('user_list_items', ['list_id' => $list, 'content_id' => $game['game']]);
        $this->get('/lists/'.$owner->id.'/show/'.$list)->assertOk()->assertSee('action="'.url($remove).'"', false);
        $this->get($remove)->assertStatus(405);
        $this->assertDatabaseHas('user_list_items', ['list_id' => $list]);

        $this->actingAs($other)->withSession(['_token' => 'fixture-csrf-token']);
        foreach ([$add, $remove, $delete] as $path) {
            $this->postJson($path, ['_token' => 'fixture-csrf-token'])->assertForbidden();
        }
        $this->get('/lists/'.$owner->id.'/show/'.$list)->assertOk()->assertDontSee('action="'.url($remove).'"', false);
        $this->actingAs($owner)->post($remove, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseMissing('user_list_items', ['list_id' => $list]);
        $this->post($delete, ['_token' => 'fixture-csrf-token'])->assertRedirect();
        $this->assertDatabaseMissing('user_lists', ['id' => $list]);
    }

    public function test_attachment_upload_is_not_csrf_exempt_but_service_auth_is_separate(): void
    {
        $this->enforceCsrf();
        $user = ArchiveFixtures::account('csrf-upload');
        $this->actingAs($user)->withSession(['_token' => 'fixture-csrf-token']);
        $this->postJson('/attachment/upload')->assertStatus(419);
        $this->postJson('/attachment/upload', ['_token' => 'wrong'])->assertStatus(419);
        $this->postJson('/attachment/upload', ['_token' => 'fixture-csrf-token'])->assertUnprocessable();
        $this->postJson('/tako/downlbla', ['id' => 1])->assertForbidden();
        $this->postJson('/tlg/webhook')->assertForbidden();
    }
}
