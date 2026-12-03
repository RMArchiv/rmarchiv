<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class EditorialAccessPolicyTest extends TestCase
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

    private function token($user): array
    {
        $token = 'editorial-fixture-'.$user->id;
        DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', $token)]);
        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_news_submission_visibility_and_approval(): void
    {
        $author = ArchiveFixtures::account('news-author');
        $other = ArchiveFixtures::account('news-other');
        $moderator = ArchiveFixtures::account('news-moderator', 'moderator');
        $this->grant('moderator', 'approve-news', 'edit-news');
        $data = ['title' => 'Unpublished fixture', 'cat' => 'General', 'msg' => 'Fixture body'];
        $this->postJson('/news', $data)->assertForbidden();
        $this->actingAs($author)->get('/news/create')->assertOk()
            ->assertSee('rm-editorial-form', false)->assertSee('for="msg"', false);
        $this->from('/news/create')->post('/news', [...$data, 'cat' => ''])
            ->assertRedirect('/news/create')->assertSessionHasErrors('cat');
        $this->get('/news/create')->assertOk()->assertSee('value="Unpublished fixture"', false)
            ->assertSee('Fixture body')->assertSee('id="cat-error"', false);
        $this->assertDatabaseMissing('news', ['title' => $data['title']]);
        $this->post('/news', $data)->assertRedirect();
        $id = DB::table('news')->where('title', $data['title'])->value('id');
        $this->assertDatabaseHas('news', ['id' => $id, 'approved' => 0, 'user_id' => $author->id]);
        $this->get('/news/'.$id)->assertOk();
        $this->actingAs($other)->getJson('/news/'.$id)->assertNotFound();
        $this->get('/news')->assertOk()->assertDontSee('Unpublished fixture');
        $this->putJson('/news/'.$id, $data)->assertForbidden();
        $this->deleteJson('/news/'.$id)->assertForbidden();
        $this->actingAs($moderator)->get('/news/'.$id.'/edit')->assertOk()
            ->assertSee('rm-editorial-form', false)->assertSee('value="Unpublished fixture"', false);
        $this->postJson('/news/'.$id.'/approve/2')->assertNotFound();
        $this->post('/news/'.$id.'/approve/1')->assertRedirect();
        $this->actingAs($other)->get('/news/'.$id)->assertOk();
        $this->actingAs($moderator)->put('/news/'.$id, [...$data, 'title' => 'Approved fixture'])->assertRedirect();
        $this->assertDatabaseHas('news', ['id' => $id, 'title' => 'Approved fixture', 'approved' => 1]);
        $this->post('/news/'.$id.'/approve/0')->assertRedirect();
        $this->actingAs($other)->getJson('/news/'.$id)->assertNotFound();
    }

    public function test_public_profile_excludes_private_or_moderated_comments_and_draft_tags(): void
    {
        $author = ArchiveFixtures::account('profile-author', 'editor');
        $viewer = ArchiveFixtures::account('profile-viewer', 'editor');
        $this->grant('editor', 'create-games');
        $game = ArchiveFixtures::game($author);
        $draft = DB::table('news')->insertGetId(['title' => 'Private fixture draft', 'news_md' => 'Draft', 'news_html' => '<p>Draft</p>', 'news_category' => 'General', 'user_id' => $author->id, 'approved' => 0]);
        $published = DB::table('news')->insertGetId(['title' => 'Published fixture news', 'news_md' => 'News', 'news_html' => '<p>News</p>', 'news_category' => 'General', 'user_id' => $author->id, 'approved' => 1]);
        foreach ([
            ['news', $draft, 'Private draft comment', 0],
            ['event', 1, 'Private event comment', 0],
            ['game', $game['game'], 'Moderated hidden comment', 1],
            ['news', $published, 'Public fixture comment', 0],
        ] as [$type, $id, $content, $deleted]) {
            DB::table('comments')->insert(['user_id' => $author->id, 'content_id' => $id,
                'content_type' => $type, 'comment_md' => $content, 'comment_html' => '<p>'.$content.'</p>',
                'vote_up' => 0, 'vote_down' => 0, 'deleted' => $deleted, 'delete_reason' => '', 'created_at' => now()]);
        }
        $url = '/users/'.$author->id;
        $this->getJson('/history/game/999999999')->assertNotFound();
        $this->getJson('/comment/success/news/'.$draft)->assertNotFound();
        $this->getJson('/comment/success/event/1')->assertNotFound();
        $this->get($url)->assertOk()->assertSee('Public fixture comment')->assertDontSee('Private draft comment')
            ->assertDontSee('Private fixture draft')->assertDontSee('Private event comment')->assertDontSee('Moderated hidden comment');
        $this->get($url.'/comments')->assertOk()->assertSee('Public fixture comment')->assertDontSee('Private draft comment')
            ->assertDontSee('Private fixture draft')->assertDontSee('Private event comment')->assertDontSee('Moderated hidden comment');
        $this->get('/users/'.$viewer->id.'/comments')->assertOk()->assertSee(__('user_pages_ui.no_comments'));
        $this->get('/users/999999999/comments')->assertNotFound();
        $restricted = ArchiveFixtures::game($author, true);
        DB::table('comments')->insert(['user_id'=>$author->id,'content_id'=>$restricted['game'],'content_type'=>'game',
            'comment_md'=>'Restricted history fixture','comment_html'=>'<p>Restricted history fixture</p>',
            'vote_up'=>0,'vote_down'=>0,'deleted'=>0,'delete_reason'=>'','created_at'=>now()]);
        for($i=0;$i<26;$i++){
            DB::table('comments')->insert(['user_id'=>$author->id,'content_id'=>$game['game'],'content_type'=>'game',
                'comment_md'=>'Public history fixture '.$i,'comment_html'=>'<p>Fixture</p>',
                'vote_up'=>0,'vote_down'=>0,'deleted'=>0,'delete_reason'=>'','created_at'=>now()]);
        }
        $history=$this->actingAs($author)->get($url.'/comments')->assertOk()->assertDontSee('Restricted history fixture')
            ->assertDontSee('Private draft comment')->assertDontSee('Private event comment')->assertDontSee('Moderated hidden comment');
        $this->assertSame(27,$history->viewData('comments')->total());
        $this->get($url.'/comments?page=2')->assertOk()->assertSee('Public fixture comment');
        $tag = ['title' => 'Private fixture tag', 'content_type' => 'news', 'content_id' => $draft];
        $this->actingAs($viewer)->postJson('/tags/create', $tag)->assertNotFound();
        $this->actingAs($author)->postJson('/tags/create', $tag)->assertNotFound();
        $this->assertDatabaseMissing('tags', ['title' => 'Private fixture tag']);
        $this->post('/tags/create', [...$tag, 'content_id' => $published])->assertRedirect();
        $this->get($url)->assertOk()->assertDontSee('Private event comment')->assertDontSee('Private draft comment');
    }

    public function test_tag_pages_escape_user_supplied_titles_and_removed_home_cloud_is_absent(): void
    {
        $editor = ArchiveFixtures::account('tag-html-editor', 'editor');
        $this->grant('editor', 'create-games');
        $game = ArchiveFixtures::game($editor);
        $title = '<b>fixture-tag</b>';
        $this->actingAs($editor)->post('/tags/create', ['title' => $title, 'content_type' => 'game', 'content_id' => $game['game']])->assertRedirect();
        // The editorial home intentionally no longer renders a tag cloud.
        $this->get('/')->assertOk()->assertDontSee('fixture-tag')->assertDontSee($title, false);
        $tag = DB::table('tags')->where('title', $title)->value('id');
        $this->get('/tags')->assertOk()->assertSee('&lt;b&gt;fixture-tag&lt;/b&gt;', false)->assertDontSee($title, false)
            ->assertSee('data-tag-card="'.$tag.'"',false)->assertViewHas('tags',fn ($tags)=>$tags->total()===1);
        $this->get('/tags?page=2')->assertOk()->assertSee(__('discovery_ui.no_tags'));
        $this->get('/tags/game/'.$tag)->assertOk()->assertSee('&lt;b&gt;fixture-tag&lt;/b&gt;', false)->assertDontSee($title, false);
    }

    public function test_cdc_permission_exact_title_and_no_duplicate(): void
    {
        $editor = ArchiveFixtures::account('cdc-editor', 'cdc-editor');
        $other = ArchiveFixtures::account('cdc-other');
        $this->grant('cdc-editor', 'admin-cdc');
        $this->get('/cdc')->assertOk()->assertSee('data-state="empty"', false)->assertDontSee(route('cdc.create'));
        $a = ArchiveFixtures::game($editor);
        $b = ArchiveFixtures::game($editor);
        DB::table('games')->where('id', $a['game'])->update(['title' => 'Fixture A', 'subtitle' => 'First']);
        DB::table('games')->where('id', $b['game'])->update(['title' => 'Fixture B', 'subtitle' => 'Second']);
        $this->actingAs($other)->getJson('/cdc/create')->assertForbidden();
        $this->postJson('/cdc', ['gamename' => 'Fixture A -=- First'])->assertForbidden();
        $response = $this->actingAs($editor)->get('/cdc/create')->assertOk()
            ->assertSee('rm-cdc-form', false)->assertSee('for="gamename"', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="row_game"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="row_game"]/ancestor::form')->length);
        $invalid = str_repeat('x', 512);
        $this->from('/cdc/create')->post('/cdc', ['gamename'=>$invalid])
            ->assertRedirect('/cdc/create')->assertSessionHasErrors('gamename');
        $this->get('/cdc/create')->assertOk()->assertSee('id="gamename-error"', false)
            ->assertSee('value="'.$invalid.'"', false);
        $this->actingAs($editor)->postJson('/cdc', ['gamename' => 'Fixture A -=- Second'])->assertNotFound();
        $this->post('/cdc', ['gamename' => 'Fixture B -=- Second'])->assertRedirect();
        $this->post('/cdc', ['gamename' => 'Fixture B -=- Second'])->assertRedirect();
        $this->assertSame(1, DB::table('games_coupdecoeur')->count());
        $this->assertDatabaseHas('games_coupdecoeur', ['game_id' => $b['game'], 'user_id' => $editor->id]);
        $this->get('/cdc')->assertOk()->assertSee('rm-catalog-row', false)
            ->assertSee('rm-cdc-awarded', false)->assertSee('Fixture B')->assertSee(route('cdc.create'));
        $this->actingAs($other)->get('/cdc')->assertOk()->assertSee('Fixture B')->assertDontSee(route('cdc.create'));
    }

    public function test_game_submission_native_fields_and_existing_or_new_developer(): void
    {
        $editor = ArchiveFixtures::account('submission-editor', 'submission-editor');
        $member = ArchiveFixtures::account('submission-member');
        $this->grant('submission-editor', 'create-games');
        $fixture = ArchiveFixtures::game($editor);
        $game = DB::table('games')->where('id', $fixture['game'])->first();
        $developer = DB::table('developer')->insertGetId([
            'name'=>'Existing submission developer', 'short'=>'', 'website_url'=>'',
            'user_id'=>$editor->id, 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        $data = ['title'=>'Submission fixture', 'subtitle'=>'Subtitle fixture',
            'maker'=>$game->maker_id, 'language'=>'en', 'license'=>$game->license_id,
            'developer'=>'Existing submission developer', 'msg'=>'**Fixture description**',
            'websiteurl'=>'https://example.invalid/game', 'youtube'=>'', 'atelier_id'=>0];
        $this->actingAs($member)->get('/games/create')->assertForbidden();
        $this->postJson('/games', $data)->assertForbidden();
        $response = $this->actingAs($editor)->get('/games/create')->assertOk()
            ->assertSee('rm-game-create-form', false)->assertSee('for="developer"', false)
            ->assertSee('data-upload-url="/attachment/content/game"', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="row_developer"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="row_developer"]/ancestor::form')->length);
        $this->assertSame(1, $xpath->query('//form//input[@id="developer"][@required]')->length);
        $this->from('/games/create')->post('/games', [...$data, 'title'=>''], ['Accept'=>'text/html'])
            ->assertRedirect('/games/create')->assertSessionHasErrors('title');
        $this->get('/games/create')->assertOk()->assertSee('id="title-error"', false)
            ->assertSee('value="Subtitle fixture"', false)->assertSee('value="Existing submission developer"', false)
            ->assertSee('value="'.$game->maker_id.'" selected', false)
            ->assertSee('value="en" selected', false)->assertSee('**Fixture description**');
        $this->post('/games', $data)->assertRedirect();
        $id = DB::table('games')->where('title', $data['title'])->value('id');
        $this->assertNotNull($id);
        $this->assertDatabaseHas('games_developer', ['game_id'=>$id, 'developer_id'=>$developer]);
        $this->assertDatabaseCount('developer', 1);
        $this->post('/games', [...$data, 'title'=>'New developer submission', 'developer'=>'New submission developer'])->assertRedirect();
        $newGame = DB::table('games')->where('title', 'New developer submission')->value('id');
        $newDeveloper = DB::table('developer')->where('name', 'New submission developer')->value('id');
        $this->assertNotNull($newDeveloper);
        $this->assertDatabaseHas('games_developer', ['game_id'=>$newGame, 'developer_id'=>$newDeveloper]);
        $this->assertDatabaseCount('developer', 2);
    }

    public function test_game_edit_relation_forms_keep_search_separate_and_support_native_input(): void
    {
        $editor = ArchiveFixtures::account('relation-editor', 'editor');
        $member = ArchiveFixtures::account('relation-member');
        $this->grant('editor', 'create-games');
        $fixture = ArchiveFixtures::game($editor);
        $base = '/games/'.$fixture['game'];
        $type = DB::table('user_credit_types')->insertGetId(['title'=>'Synthetic credit']);
        $this->actingAs($member)->get($base.'/edit')->assertForbidden();
        $response = $this->actingAs($editor)->get($base.'/edit')->assertOk()
            ->assertSee(route('gamefiles.index', $fixture['game']))
            ->assertDontSee(route('screenshot.create', [$fixture['game'],1]));
        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(2,$xpath->query('//*[@id="rm-relation-developer" or @id="rm-relation-user"]')->length);
        $this->assertSame(0,$xpath->query('//*[@id="rm-relation-developer" or @id="rm-relation-user"]/ancestor::form')->length);
        $this->assertSame(2,$xpath->query('//form//input[@required][@id="developer" or @id="user"]')->length);
        $this->post($base.'/developer',['developer'=>'Synthetic relation developer'])->assertRedirect($base.'/edit');
        $this->from($base.'/edit')->post($base.'/credit',['user'=>'Missing member','credit'=>$type])
            ->assertRedirect($base.'/edit')->assertSessionHasErrors('user');
        $this->get($base.'/edit')->assertOk()->assertSee('value="Missing member"',false)->assertSee('id="user-error"',false);
        $this->post($base.'/credit',['user'=>$member->name,'credit'=>$type])->assertRedirect($base.'/edit');
        $this->assertDatabaseHas('user_credits',['game_id'=>$fixture['game'],'user_id'=>$member->id,'credit_type_id'=>$type]);
        $this->get($base.'/edit')->assertOk()->assertSee('Synthetic relation developer')->assertSee('Synthetic credit');
    }

    public function test_developer_relations_require_editor_and_matching_game(): void
    {
        $editor = ArchiveFixtures::account('dev-editor', 'editor');
        $other = ArchiveFixtures::account('dev-other');
        $this->grant('editor', 'create-games');
        $a = ArchiveFixtures::game($editor);
        $b = ArchiveFixtures::game($editor);
        $developer = DB::table('developer')->insertGetId(['name' => 'Fixture developer', 'short' => '', 'website_url' => '', 'user_id' => $editor->id]);
        $url = '/games/'.$a['game'].'/developer';
        $this->actingAs($other)->postJson($url, ['developer' => 'Fixture developer'])->assertForbidden();
        $this->actingAs($editor)->post($url, ['developer' => 'Fixture developer'])->assertRedirect();
        $this->post($url, ['developer' => 'Fixture developer'])->assertRedirect();
        $this->assertSame(1, DB::table('games_developer')->where('game_id', $a['game'])->count());
        $this->postJson('/games/'.$b['game'].'/developer/delete', ['devid' => $developer])->assertNotFound();
        $this->post($url.'/delete', ['devid' => $developer])->assertRedirect();
        $this->assertDatabaseMissing('games_developer', ['game_id' => $a['game'], 'developer_id' => $developer]);
        $this->getJson('/developer/999999999')->assertNotFound();
    }

    public function test_web_and_api_comment_rights_and_moderation(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $writer = ArchiveFixtures::account('comment-writer', 'writer');
        $other = ArchiveFixtures::account('comment-other');
        $moderator = ArchiveFixtures::account('comment-mod', 'moderator');
        $this->grant('writer', 'create-game-comments');
        $this->grant('moderator', 'admin-comments');
        $game = ArchiveFixtures::game($writer);
        $data = ['content_type' => 'game', 'content_id' => $game['game'], 'msg' => 'Fixture comment', 'rating' => 'up'];
        $this->actingAs($other)->postJson('/comment', $data)->assertForbidden();
        $this->actingAs($writer)->postJson('/comment', [...$data, 'content_id' => 999999999])->assertNotFound();
        $this->postJson('/comment', [...$data, 'content_type' => 'user'])->assertUnprocessable();
        $this->post('/comment', $data)->assertRedirect();
        $this->post('/comment', [...$data, 'msg' => 'Second comment'])->assertRedirect();
        $id = DB::table('comments')->where('comment_md', 'Fixture comment')->value('id');
        $this->assertSame(1, (int) DB::table('comments')->where('content_id', $game['game'])->sum('vote_up'));
        $this->postJson('/comment/delete/'.$id, ['reason' => 'Not allowed'])->assertForbidden();
        $this->actingAs($moderator)->post('/comment/delete/'.$id, ['reason' => 'Moderated'])->assertRedirect();
        $this->assertDatabaseHas('comments', ['id' => $id, 'deleted' => 1]);
        $this->assertDatabaseHas('games', ['id' => $game['game'], 'voteup' => 0, 'comments' => 1]);
        $this->getJson('/api/v3/comments?type=game&id='.$game['game'])->assertOk()->assertJsonCount(1, 'data');
        $this->post('/comment/restore/'.$id)->assertRedirect();
        $this->assertDatabaseHas('comments', ['id' => $id, 'deleted' => 0]);
        $this->assertDatabaseHas('games', ['id' => $game['game'], 'voteup' => 1, 'comments' => 2]);
        $api = ['type' => 'game', 'id' => $game['game'], 'comment' => 'API comment'];
        $this->postJson('/api/v3/comments', $api, $this->token($other))->assertForbidden();
        $headers = $this->token($writer);
        $this->postJson('/api/v3/comments', [...$api, 'id' => 999999999], $headers)->assertNotFound();
        $this->postJson('/api/v3/comments', [...$api, 'comment' => ['bad']], $headers)->assertUnprocessable();
        $this->postJson('/api/v3/comments', $api, $headers)->assertCreated();
        $this->assertDatabaseHas('comments', ['user_id' => $writer->id, 'comment_md' => 'API comment']);
        $this->getJson('/api/v3/comments?type=game&id=999999999')->assertNotFound();
    }

    public function test_resource_wizard_retains_step_and_scalar_values_after_validation(): void
    {
        $editor = ArchiveFixtures::account('resource-wizard-editor', 'editor');
        $member = ArchiveFixtures::account('resource-wizard-member');
        $this->grant('editor', 'create-games');
        $path = '/resources/create';
        $this->actingAs($member)->getJson($path)->assertForbidden();
        $this->actingAs($editor)->get($path)->assertOk()
            ->assertSee('rm-resource-wizard', false)->assertSee('name="step" value="2"', false)
            ->assertDontSee('id="fine-uploader"', false);
        $this->post($path, ['step'=>2, 'type'=>'gfx'])->assertOk()
            ->assertSee('name="step" value="3"', false)->assertSee('value="charset"', false);
        $this->post($path, ['step'=>3, 'type'=>'gfx', 'cat'=>'charset'])->assertOk()
            ->assertSee('name="step" value="4"', false)->assertSee('for="title"', false);
        $details = ['step'=>4,'type'=>'gfx','cat'=>'charset','title'=>'Fixture wizard','desc'=>'Fixture description','content_type'=>'url'];
        $this->from($path)->post($path, [...$details,'desc'=>''])->assertRedirect($path)->assertSessionHasErrors('desc');
        $this->get($path)->assertOk()->assertSee('name="step" value="4"', false)
            ->assertSee('value="Fixture wizard"', false)->assertSee('id="desc-error"', false);
        $this->post($path, $details)->assertOk()->assertSee('name="step" value="5"', false)
            ->assertSee('for="url"', false)->assertDontSee('id="fine-uploader"', false);
        $this->from($path)->post($path.'/store', [...$details,'step'=>5,'url'=>'invalid'])
            ->assertRedirect($path)->assertSessionHasErrors('url');
        $this->get($path)->assertOk()->assertSee('name="step" value="5"', false)
            ->assertSee('value="Fixture wizard"', false)->assertSee('value="Fixture description"', false)
            ->assertSee('value="invalid"', false)->assertSee('id="url-error"', false);
        $this->post($path, [...$details,'content_type'=>'archive'])->assertOk()
            ->assertSee('id="fine-uploader"', false)->assertSee('id="qq-template"', false)
            ->assertSee(__('resource_upload.choose'))->assertSee(__('resource_upload.drop'))
            ->assertSee('aria-label="'.__('resource_upload.cancel').'"', false);
        $this->assertDatabaseMissing('resources', ['title'=>'Fixture wizard']);
    }

    public function test_resource_creation_checks_permission_types_and_url(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Obyx::class]);
        $editor = ArchiveFixtures::account('resource-editor', 'editor');
        $other = ArchiveFixtures::account('resource-other');
        $this->grant('editor', 'create-games');
        $data = ['step' => 5, 'type' => 'gfx', 'cat' => 'charset', 'title' => 'Fixture resource',
            'desc' => 'Fixture description', 'content_type' => 'url', 'url' => 'https://example.invalid/resource'];
        $this->actingAs($other)->postJson('/resources/create/store', $data)->assertForbidden();
        $this->actingAs($editor)->postJson('/resources/create/store', [...$data, 'type' => 'invalid'])->assertUnprocessable();
        $this->postJson('/resources/create/store', [...$data, 'url' => 'file:///etc/passwd'])->assertUnprocessable();
        $this->postJson('/resources/create/store', [...$data, 'content_type' => 'archive', 'uuid' => '../invalid', 'ext' => 'zip'])->assertUnprocessable();
        $this->post('/resources/create/store', $data)->assertRedirect(route('resources'));
        $id = DB::table('resources')->where('title', 'Fixture resource')->value('id');
        $this->assertDatabaseHas('resources', ['id' => $id, 'user_id' => $editor->id, 'desc_md' => 'Fixture description']);
        $this->getJson('/resources/sfx/charset/'.$id)->assertNotFound();
        $path = '/resources/gfx/charset/'.$id;
        $this->get($path)->assertOk()->assertSee('https://example.invalid/resource')
            ->assertSee(__('app.no_comments_available'))->assertDontSee('data-rmarchiv-editor', false);
        $this->grant('editor', 'create-game-comments');
        $this->actingAs($editor->fresh())->get($path)->assertOk()->assertSee('data-rmarchiv-editor', false)
            ->assertSee('for="msg"', false)->assertSee('id="rating-up"', false);
        $success = route('news.comment.add.success',['resource',$id]);
        $this->post('/comment', ['content_id'=>$id,'content_type'=>'resource','msg'=>'Fixture resource review','rating'=>'up'])->assertRedirect($success);
        $this->get($success)->assertOk()->assertSee('data-state="success"',false)
            ->assertSee(__('app.msgbox.comment.title'))->assertSee('href="'.url($path).'"',false);
        $this->assertDatabaseHas('comments', ['content_id'=>$id,'content_type'=>'resource','vote_up'=>1,'comment_md'=>'Fixture resource review']);
        $this->get($path)->assertOk()->assertSee('Fixture resource review')->assertSee('data-resource-average>1.00', false)
            ->assertDontSee('id="rating-up"', false);
        DB::table('comments')->where('content_type','resource')->where('content_id',$id)->update(['deleted'=>1]);
        $this->get($path)->assertOk()->assertDontSee('Fixture resource review')->assertSee('data-resource-average>0.00', false);
        DB::table('resources')->where('id',$id)->update(['content_path'=>'javascript:alert(1)']);
        $this->get($path)->assertOk()->assertSee(__('info_ui.unsafe_url'))->assertDontSee('href="javascript:',false);
    }
}
