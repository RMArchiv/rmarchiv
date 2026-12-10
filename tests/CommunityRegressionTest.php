<?php

declare(strict_types=1);

namespace Tests;

use App\Events\Obyx;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\Support\ArchiveFixtures;

final class CommunityRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        $admin = ArchiveFixtures::account('community-admin', 'admin');
        $roleId = DB::table('user_roles')->where('name', 'admin')->value('id');
        foreach (['login', 'admin-user', 'admin-games', 'create-games', 'create-shoutbox', 'create-threads', 'create-posts', 'create-news-comments', 'create-game-comments'] as $permission) {
            $id = DB::table('user_permissions')->insertGetId(['name' => $permission]);
            DB::table('user_permission_role')->insert(['role_id' => $roleId, 'permission_id' => $id]);
        }

        return $admin->fresh();
    }

    public function test_https_config_forces_secure_form_urls_even_in_local_environment(): void
    {
        config(['app.url' => 'https://archive.example.invalid']);
        (new AppServiceProvider($this->app))->boot();

        try {
            $this->get('http://archive.example.invalid/login')->assertOk()
                ->assertSee('action="https://archive.example.invalid/login"', false)
                ->assertSee('action="https://archive.example.invalid/search"', false)
                ->assertDontSee('action="http://archive.example.invalid/', false);
        } finally {
            URL::forceScheme(null);
        }
    }

    public function test_logged_in_admin_can_render_game_and_editor_with_correct_route_parameters(): void
    {
        $admin = $this->admin();
        $game = ArchiveFixtures::game($admin);
        $this->actingAs($admin)->get('/games/'.$game['game'])->assertOk()
            ->assertSee(route('games.edit', ['game' => $game['game']]))
            ->assertSee('data-rmarchiv-editor', false);
    }

    public function test_admin_community_forms_and_posts_are_available(): void
    {
        Event::fake([Obyx::class]);
        $admin = $this->admin();
        $other = ArchiveFixtures::account('community-recipient');
        $cat = DB::table('board_cats')->insertGetId(['order' => 1, 'title' => 'Fixture category', 'desc' => 'Fixture', 'last_user_id' => $admin->id, 'last_created_at' => now(), 'created_at' => now()]);
        $thread = DB::table('board_threads')->insertGetId(['cat_id' => $cat, 'user_id' => $admin->id, 'title' => 'Fixture thread', 'closed' => 0, 'pinned' => 0, 'last_user_id' => $admin->id, 'last_created_at' => now(), 'created_at' => now()]);
        DB::table('board_posts')->insert(['cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $admin->id, 'content_md' => 'Initial fixture post', 'content_html' => '<p>Initial fixture post</p>', 'created_at' => now()]);
        $news = DB::table('news')->insertGetId(['title' => 'Fixture news', 'news_md' => 'Fixture news body', 'news_html' => '<p>Fixture news body</p>', 'news_category' => 'General', 'user_id' => $admin->id, 'approved' => 1, 'created_at' => now()]);

        $this->actingAs($admin)->get('/')->assertOk()->assertSee('name="shout"', false);
        $this->post('/shoutbox', ['shout' => 'Fixture shout'])->assertRedirect(route('home'));
        $this->assertDatabaseHas('shoutbox', ['user_id' => $admin->id, 'shout_md' => 'Fixture shout']);

        $this->get('/board/thread/'.$thread.'?page=1')->assertOk()->assertSee('data-rmarchiv-editor', false);
        $this->post('/board/thread/'.$thread, ['catid' => $cat, 'msg' => 'Fixture reply'])->assertRedirect();
        $this->assertDatabaseHas('board_posts', ['thread_id' => $thread, 'user_id' => $admin->id, 'content_md' => 'Fixture reply']);

        $this->get('/news/'.$news)->assertOk()->assertSee('data-rmarchiv-editor', false);
        $this->post('/comment', ['content_id' => $news, 'content_type' => 'news', 'msg' => 'Fixture news comment'])->assertRedirect();
        $this->assertDatabaseHas('comments', ['content_id' => $news, 'content_type' => 'news', 'user_id' => $admin->id, 'comment_md' => 'Fixture news comment']);

        $this->get('/messages/create?preselect[]='.$other->id)->assertOk()
            ->assertSee('data-rmarchiv-editor', false);
        $this->post('/messages', ['subject' => 'Fixture PN', 'msg' => 'Fixture private message', 'recipients' => [$other->id]])->assertRedirect('/messages');
        $this->assertDatabaseHas('messenger_messages', ['user_id' => $admin->id, 'body' => 'Fixture private message']);
    }

    public function test_shoutbox_editorial_views_and_form_errors(): void
    {
        Event::fake([Obyx::class]);
        $admin = $this->admin();
        $reader = ArchiveFixtures::account('shout-layout-reader');
        $this->get('/shoutbox')->assertOk()->assertSee('data-state="empty"', false);
        $this->actingAs($admin)->get('/')->assertOk()
            ->assertSee('for="onelinermsg"', false)->assertSee('maxlength="300"', false);
        $long = str_repeat('x', 301);
        $this->from('/')->post('/shoutbox', ['shout'=>$long])
            ->assertRedirect('/')->assertSessionHasErrors('shout');
        $this->get('/')->assertOk()->assertSee('id="onelinermsg-error"', false)
            ->assertSee('aria-invalid="true"', false)->assertSee('value="'.$long.'"', false)
            ->assertSee('class="rm-landing-disclosure"  open ', false);
        $this->post('/shoutbox', ['shout'=>'**Fixture message**'])->assertRedirect(route('home'));
        $this->get('/')->assertOk()->assertSee('rm-shout-entry', false)
            ->assertSee('<strong>Fixture message</strong>', false);
        $this->actingAs($reader)->get('/shoutbox')->assertOk()
            ->assertSee('rm-shout-entry', false)->assertSee('<strong>Fixture message</strong>', false)
            ->assertDontSee('name="shout"', false);
        $this->postJson('/shoutbox', ['shout'=>'Forbidden'])->assertForbidden();
        for ($i=0; $i<26; $i++) {
            DB::table('shoutbox')->insert(['user_id'=>$admin->id,'shout_md'=>'Page fixture '.$i,
                'shout_html'=>'','created_at'=>now()->addSeconds($i+1)]);
        }
        $this->get('/shoutbox')->assertOk()->assertSee('Page fixture 25')->assertDontSee('Fixture message');
        $this->get('/shoutbox?page=2')->assertOk()->assertSee('Fixture message')->assertDontSee('Page fixture 25');
    }

    public function test_shoutbox_post_with_real_obyx_listener(): void
    {
        $admin = $this->admin();
        \Illuminate\Support\Facades\Log::spy();
        $this->actingAs($admin)->get('/')->assertOk();
        $this->post('/shoutbox', ['shout'=>'Real listener fixture'])->assertRedirect(route('home'));
        $this->get('/')->assertOk()->assertSee('Real listener fixture');
        $this->assertDatabaseHas('shoutbox', ['user_id'=>$admin->id, 'shout_md'=>'Real listener fixture']);
        $this->assertDatabaseCount('user_obyx', 0);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')
            ->with('Missing Obyx reward definition', ['reason'=>'shoutbox'])->once();

        $reward = DB::table('obyx')->insertGetId(['value'=>3,'reason'=>'shoutbox','reason_visible'=>'Synthetic shout reward']);
        $this->post('/shoutbox', ['shout'=>'Configured reward fixture'])->assertRedirect(route('home'));
        $this->get('/')->assertOk()->assertSee('Configured reward fixture');
        $this->assertDatabaseHas('user_obyx', ['user_id'=>$admin->id,'obyx_id'=>$reward]);
        $this->assertDatabaseCount('user_obyx', 1);
        $this->assertDatabaseCount('shoutbox', 2);
    }

    public function test_shoutbox_invalidates_warm_home_cache_for_all_members(): void
    {
        Event::fake([Obyx::class]);
        $admin = $this->admin();
        $reader = ArchiveFixtures::account('shout-reader');
        $this->actingAs($reader)->get('/')->assertOk()->assertDontSee('Fresh shout fixture');
        $key = \App\Models\Shoutbox::HOME_CACHE_KEY;
        $this->assertTrue(\Cache::has($key));
        \Cache::put('home.stats', ['fixture' => true], 600);
        \Cache::put('home.unrelated.fixture', 'unchanged', 600);

        $this->actingAs($admin)->postJson('/shoutbox', ['shout' => ''])->assertUnprocessable();
        $this->postJson('/shoutbox', ['shout' => '[rmarchiv-qa test dev] forbidden fixture'])->assertUnprocessable();
        $this->assertDatabaseCount('shoutbox',0);
        Event::assertNotDispatched(Obyx::class);
        $this->assertTrue(\Cache::has($key));

        $this->post('/shoutbox', ['shout' => 'Fresh shout fixture'])->assertRedirect(route('home'));
        $this->assertFalse(\Cache::has($key));
        $this->assertFalse(\Cache::has('home.stats'));
        $this->assertSame('unchanged', \Cache::get('home.unrelated.fixture'));
        $this->get('/')->assertOk()->assertSee('Fresh shout fixture');
        $cached = \Cache::get($key);
        $this->assertIsArray($cached);
        $this->assertCount(1,$cached);
        $this->assertSame(['shout_md','shout_html','created_at','user'],array_keys($cached[0]));
        $this->assertSame(['id'=>$admin->id,'name'=>$admin->name],$cached[0]['user']);
        $this->assertSame('Fresh shout fixture',$cached[0]['shout_md']);
        $this->assertIsString($cached[0]['created_at']);
        $this->assertIsString($cached[0]['shout_html']);
        $this->assertSame($cached,unserialize(serialize($cached),['allowed_classes'=>false]));
        $this->actingAs($reader)->get('/')->assertOk()->assertSee('Fresh shout fixture');
        $this->get('/shoutbox')->assertOk()->assertSee('Fresh shout fixture');
    }

    public function test_settings_redirect_to_settings_not_last_requested_logo(): void
    {
        $user = ArchiveFixtures::account('settings-redirect');
        $this->actingAs($user)->withSession(['_previous' => ['url' => url('/logo/get/8')]])
            ->post('/user_settings/change_language', ['language' => 'de'])->assertRedirect(route('user-settings'));
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'language' => 'de']);
        $this->withSession(['_previous' => ['url' => url('/logo/get/8')]])
            ->post('/user_Settings/change_download_template', ['download_template' => '{title}.{ext}'])->assertRedirect(route('user-settings'));
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'download_template' => '{title}.{ext}']);
    }
}
