<?php

declare(strict_types=1);

namespace Tests;

use App\Support\HeaderLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class RemainingAccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function grant(string $role, string ...$permissions): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        foreach ($permissions as $permission) {
            $id = DB::table('user_permissions')->where('name', $permission)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    public function test_award_relations_and_editor_permission(): void
    {
        $editor = ArchiveFixtures::account('award-editor', 'editor');
        $member = ArchiveFixtures::account('award-member');
        $this->grant('editor', 'create-games');
        $game = ArchiveFixtures::game($editor);
        $this->get('/awards')->assertOk()->assertSee('data-state="empty"', false);
        $this->actingAs($member)->get('/awards')->assertOk()->assertDontSee(route('awards.create'));
        $this->getJson('/awards/create')->assertForbidden();
        $this->actingAs($member)->postJson('/awards/store/page', ['awardpage' => 'Fixture page'])->assertForbidden();
        $this->actingAs($editor)->postJson('/awards/store/page', ['awardpage' => 'Fixture page', 'awardpageurl' => 'javascript:alert(1)'])->assertUnprocessable();
        $response = $this->get('/awards/create')->assertOk()->assertSee('id="awardpage-title"', false)->assertSee('id="awardpage-id"', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(2, $xpath->query('//*[@id="row_awardpage" or @id="row_awardname"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="row_awardpage" or @id="row_awardname"]/ancestor::form')->length);
        $this->from('/awards/create')->post('/awards/store/page', ['award_form'=>'page','awardpage'=>'Fixture page','awardpageurl'=>'bad'])
            ->assertRedirect('/awards/create')->assertSessionHasErrors('awardpageurl');
        $this->get('/awards/create')->assertOk()->assertSee('value="Fixture page"', false)->assertSee('id="awardpageurl-error"', false);
        $this->post('/awards/store/page', ['awardpage' => 'Fixture page'])->assertRedirect();
        $page = DB::table('award_pages')->where('title', 'Fixture page')->value('id');
        $this->post('/awards/store/page', ['awardpage' => 'Other page'])->assertRedirect();
        $other = DB::table('award_pages')->where('title', 'Other page')->value('id');
        $this->post('/awards/store/cat', ['awardpage' => $page, 'awardname' => 'Fixture award', 'awarddate_year' => 2020, 'awarddate_month' => 0])->assertRedirect();
        $cat = DB::table('award_cats')->where('title', 'Fixture award')->value('id');
        $this->get('/awards/'.$cat)->assertOk()->assertSee('data-state="empty"', false);
        $this->from('/awards/create')->post('/awards/store/cat', ['award_form'=>'category','awardpage'=>$page,'awardname'=>'','awarddate_year'=>2020,'awarddate_month'=>0])
            ->assertRedirect('/awards/create')->assertSessionHasErrors('awardname');
        $this->get('/awards/create')->assertOk()->assertSee('id="awardname-error"', false)->assertSee('value="'.$page.'" selected', false);
        $this->postJson('/awards/store/subcat', ['award' => "$other-$cat", 'awardsubcat' => 'Bad relation'])->assertNotFound();
        $this->post('/awards/store/subcat', ['award' => "$page-$cat", 'awardsubcat' => 'Fixture category'])->assertRedirect();
        $subcat = DB::table('award_subcats')->where('title', 'Fixture category')->value('id');
        $this->get('/awards/'.$cat)->assertOk()->assertSee('Fixture category')->assertSee(route('awards.gameadd', $subcat));
        $response = $this->get('/awards/gameadd/'.$subcat)->assertOk()->assertSee('for="game"', false);
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="row_game"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="row_game"]/ancestor::form')->length);
        $data = ['game' => $game['game'], 'place' => 1, 'subcatid' => $subcat, 'desc'=>'Fixture points'];
        $this->from('/awards/gameadd/'.$subcat)->post('/awards/gameadd', [...$data, 'place'=>-1])
            ->assertRedirect('/awards/gameadd/'.$subcat)->assertSessionHasErrors('place');
        $this->get('/awards/gameadd/'.$subcat)->assertOk()->assertSee('id="place-error"', false)->assertSee('value="Fixture points"', false);
        $this->postJson('/awards/gameadd', [...$data, 'game' => 999999999])->assertUnprocessable();
        $this->post('/awards/gameadd', $data)->assertRedirect();
        $this->post('/awards/gameadd', $data)->assertRedirect();
        $this->assertSame(1, DB::table('games_awards')->where('game_id', $game['game'])->count());
        $this->assertDatabaseHas('games_awards', ['award_page_id' => $page, 'award_cat_id' => $cat, 'award_subcat_id' => $subcat]);
        $this->get('/awards/'.$cat)->assertOk()->assertSee('rm-catalog-row', false)->assertSee('Fixture points');
        $this->actingAs($member)->get('/awards/'.$cat)->assertOk()->assertDontSee(route('awards.gameadd', $subcat));
        $this->getJson('/awards/gameadd/'.$subcat)->assertForbidden();
    }

    public function test_faq_editorial_views_and_validation_recovery(): void
    {
        $editor = ArchiveFixtures::account('faq-layout-editor', 'editor');
        $member = ArchiveFixtures::account('faq-layout-member');
        $this->grant('editor', 'create-faq');
        $this->get('/faq')->assertOk()->assertSee('data-state="empty"', false);
        $this->actingAs($member)->getJson('/faq/create')->assertForbidden();
        $this->actingAs($editor)->get('/faq/create')->assertOk()
            ->assertSee('rm-editorial-form', false)->assertSee('for="msg"', false);
        $data = ['cat'=>'Fixture & category', 'title'=>'A <question>', 'msg'=>'**Fixture answer**'];
        $this->from('/faq/create')->post('/faq', [...$data, 'title'=>''])
            ->assertRedirect('/faq/create')->assertSessionHasErrors('title');
        $this->get('/faq/create')->assertOk()->assertSee('Fixture &amp; category', false)
            ->assertSee('**Fixture answer**')->assertSee('id="title-error"', false);
        $this->post('/faq', $data)->assertRedirect();
        $id = DB::table('faq')->where('title', $data['title'])->value('id');
        $this->get('/faq')->assertOk()->assertSee('<details id="question'.$id.'">', false)
            ->assertSee('A &lt;question&gt;', false)->assertSee('<strong>Fixture answer</strong>', false)
            ->assertSee(route('faq.edit', $id));
        $this->get('/faq/'.$id.'/edit')->assertOk()->assertSee('A &lt;question&gt;', false)
            ->assertSee('**Fixture answer**');
        $this->from('/faq/'.$id.'/edit')->post('/faq/'.$id, [...$data, 'msg'=>''])
            ->assertRedirect('/faq/'.$id.'/edit')->assertSessionHasErrors('msg');
        $this->get('/faq/'.$id.'/edit')->assertOk()->assertSee('id="msg-error"', false)
            ->assertSee('aria-describedby="msg-error"', false);
        $this->actingAs($member)->get('/faq')->assertOk()->assertDontSee(route('faq.edit', $id))
            ->assertSee('<strong>Fixture answer</strong>', false);
        $this->getJson('/faq/'.$id.'/edit')->assertForbidden();
        $this->assertDatabaseHas('faq', ['id'=>$id, 'desc_md'=>'**Fixture answer**']);
    }

    public function test_faq_and_shoutbox_permission_validation_and_attribution(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $editor = ArchiveFixtures::account('faq-editor', 'editor');
        $member = ArchiveFixtures::account('faq-member');
        $this->grant('editor', 'create-faq', 'create-shoutbox');
        $faq = ['cat' => 'Fixture', 'title' => 'Question', 'msg' => 'Answer'];
        $this->actingAs($member)->postJson('/faq', $faq)->assertForbidden();
        $this->postJson('/shoutbox', ['shout' => 'Unauthorized'])->assertForbidden();
        $this->actingAs($editor)->post('/faq', $faq)->assertRedirect();
        $id = DB::table('faq')->where('title', 'Question')->value('id');
        $this->assertDatabaseHas('faq', ['id' => $id, 'user_id' => $editor->id, 'desc_md' => 'Answer']);
        $this->postJson('/faq/999999999', $faq)->assertNotFound();
        $this->post('/faq/'.$id, [...$faq, 'msg' => 'Updated'])->assertRedirect();
        $this->assertDatabaseHas('faq', ['id' => $id, 'desc_md' => 'Updated']);
        $this->postJson('/shoutbox', ['shout' => ['bad']])->assertUnprocessable();
        $this->post('/shoutbox', ['shout' => 'Hello'])->assertRedirect();
        $this->assertDatabaseHas('shoutbox', ['shout_md' => 'Hello', 'user_id' => $editor->id]);
        $long = str_repeat('a', 300);
        $this->post('/shoutbox', ['shout' => $long])->assertRedirect();
        $this->assertDatabaseHas('shoutbox', ['shout_md' => $long]);
        $this->postJson('/shoutbox', ['shout' => $long.'a'])->assertUnprocessable();
    }

    public function test_logo_vote_once_and_admin_removal_is_non_destructive(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $member = ArchiveFixtures::account('logo-member');
        $admin = ArchiveFixtures::account('logo-admin', 'admin');
        $this->grant('admin', 'admin-games');
        $id = DB::table('logos')->insertGetId(['title' => 'Fixture logo', 'extension' => 'image/png', 'filename' => 'logos/fixture.png', 'user_id' => $member->id]);
        $this->actingAs($member)->get('/logo/vote')->assertOk()->assertSee('data-logo-vote', false)->assertSee('Fixture logo');
        $this->get('/logo/admin')->assertForbidden();
        $this->postJson('/logo/vote/'.$id, ['value' => 2])->assertUnprocessable();
        $this->postJson('/logo/vote/999999999', ['value' => 1])->assertNotFound();
        $this->post('/logo/vote/'.$id, ['value' => 1])->assertRedirect();
        $this->post('/logo/vote/'.$id, ['value' => 0])->assertRedirect();
        $this->assertSame(1, DB::table('logo_votes')->where('logo_id', $id)->count());
        $this->assertDatabaseHas('logo_votes', ['logo_id' => $id, 'user_id' => $member->id, 'up' => 1]);
        $this->get('/logo/vote')->assertOk()->assertSee('data-logo-empty', false)->assertDontSee('data-logo-vote', false);
        $this->postJson('/logo/admin/delete/'.$id)->assertForbidden();
        DB::table('logo_votes')->insert(['logo_id'=>$id,'user_id'=>$admin->id,'up'=>0,'down'=>1,'deleted_at'=>now()]);
        $this->actingAs($admin)->get('/logo/admin')->assertOk()->assertSee('data-logo-card="'.$id.'"', false)
            ->assertSee(__('logo_ui.up', ['count'=>1]))->assertSee(__('logo_ui.down', ['count'=>0]));
        $this->post('/logo/admin/delete/'.$id)->assertRedirect();
        $this->assertSoftDeleted('logos', ['id' => $id]);
        $this->getJson('/api/v3/logos/'.$id)->assertNotFound();
        $this->postJson('/logo/vote/'.$id, ['value' => 1])->assertNotFound();
    }

    public function test_header_logo_remains_renderable_across_persistent_cache_hits_and_invalidation(): void
    {
        $path = sys_get_temp_dir().'/rm-logo-cache-'.bin2hex(random_bytes(12));
        config([
            'cache.default' => 'logo-fixture',
            'cache.stores.logo-fixture' => ['driver' => 'file', 'path' => $path],
        ]);
        $this->assertFalse(config('cache.serializable_classes'));
        $cache = Cache::store('logo-fixture');
        try {
            \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
            $member = ArchiveFixtures::account('logo-cache-member');
            $admin = ArchiveFixtures::account('logo-cache-admin', 'admin');
            $this->grant('admin', 'admin-games');
            $id = DB::table('logos')->insertGetId([
                'title' => 'Synthetic cached logo', 'extension' => 'image/png',
                'filename' => 'logos/cache-fixture.png', 'user_id' => $member->id,
            ]);
            $this->actingAs($member)->get('/logo/vote')->assertOk()
                ->assertSee('rm-brand-fallback', false);
            $this->post('/logo/vote/'.$id, ['value' => 1])->assertRedirect();
            $this->assertFalse($cache->has(HeaderLogo::CACHE_KEY));
            // Legacy object payload must never be rehydrated by the new header.
            $cache->put('header.random_logo', (object) ['logoid' => 999999, 'title' => 'Stale fixture'], 600);
            $this->get('/logo/vote')->assertOk()->assertSee('data-logo-empty', false)
                ->assertSee('alt="Synthetic cached logo"', false)->assertDontSee('Stale fixture');
            $this->assertSame(['logoid' => $id, 'title' => 'Synthetic cached logo', 'id' => $member->id, 'name' => $member->name], $cache->get(HeaderLogo::CACHE_KEY));
            \Auth::logout();
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $this->get('/login')->assertOk()->assertSee('id="email"', false)
                    ->assertSee('alt="Synthetic cached logo"', false);
                $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($query) => str_contains($query['query'], 'logo_votes')));
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $cache->put(HeaderLogo::CACHE_KEY, (object) ['logoid' => $id], 600);
            $this->get('/login')->assertOk()->assertSee('rm-brand-fallback', false);
            $cache->forget(HeaderLogo::CACHE_KEY);
            $this->actingAs($admin)->get('/logo/admin')->assertOk()
                ->assertSee('alt="Synthetic cached logo"', false);
            $this->post('/logo/admin/delete/'.$id)->assertRedirect();
            $this->assertFalse($cache->has(HeaderLogo::CACHE_KEY));
            $this->assertFalse($cache->has('header.random_logo'));
            $this->get('/logo/admin')->assertOk()->assertSee('rm-brand-fallback', false)
                ->assertDontSee('alt="Synthetic cached logo"', false);
            $this->assertSoftDeleted('logos', ['id' => $id]);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_uploads_require_existing_parent_and_authentication(): void
    {
        $editor = ArchiveFixtures::account('upload-editor', 'editor');
        $this->grant('editor', 'create-games', 'create-game-screenshots');
        $this->postJson('/attachment/upload', [])->assertUnauthorized();
        $this->actingAs($editor)->postJson('/attachment/upload', [])->assertUnprocessable();
        $this->post('/attachment/upload', ['upload' => UploadedFile::fake()->image('fixture.png')], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('success', 1);
        $this->post('/games/999999999/gamefiles/upload', ['qqfile' => UploadedFile::fake()->createWithContent('fixture.zip', 'fixture')], ['Accept' => 'application/json'])->assertNotFound();
        $this->postJson('/games/999999999/screenshot/upload/1', [])->assertNotFound();
        $this->assertSame([], Storage::disk('staged_uploads')->allFiles());
    }

    public function test_player_rejects_forbidden_files_and_foreign_index(): void
    {
        $user = ArchiveFixtures::account('player-member');
        $allowed = ArchiveFixtures::game($user);
        $foreign = ArchiveFixtures::game($user);
        $forbidden = ArchiveFixtures::game($user, false, true);
        $index = DB::table('player_indexjson')->insertGetId(['gamefile_id' => $foreign['file'], 'key' => 'fixture', 'value' => 'fixture', 'filename' => 'fixture']);
        $this->actingAs($user)->getJson('/player/'.$allowed['file'].'/games/default/'.$index)->assertNotFound();
        foreach ([
            '/player/'.$forbidden['file'].'/play',
            '/player/'.$forbidden['file'].'/games/default/index.json',
            '/player/'.$forbidden['file'].'/games/default/'.$index,
            '/player/'.$forbidden['file'].'/games/default/rtp/fixture.png',
            '/playermv/'.$forbidden['file'].'/play',
            '/playermv/'.$forbidden['file'].'/js/plugins/OrangeMouseData.js',
        ] as $path) {
            $this->getJson($path)->assertForbidden();
        }
        $this->get('/player/'.$allowed['file'].'/play')->assertOk()->assertSee('class="card rm-easyrpg"',false)
            ->assertSee('id="canvas" tabindex="0"',false)->assertSee(__('error_ui.fullscreen'))
            ->assertSee(__('error_ui.back_game'));
        $this->getJson('/player/'.$allowed['file'].'/games/default/index.json')->assertOk();
        $this->getJson('/playtime')->assertStatus(501);
        $this->postJson('/easyticket/storeconsole', [])->assertStatus(501);
    }
}
