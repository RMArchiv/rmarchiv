<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class AliasCurationTest extends TestCase
{
    use RefreshDatabase;

    private function grant(string $role, string $name): void
    {
        $permission = DB::table('user_permissions')->where('name',$name)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>$name]);
        DB::table('user_permission_role')->insertOrIgnore([
            'role_id'=>DB::table('user_roles')->where('name',$role)->value('id'),
            'permission_id'=>$permission,
        ]);
    }

    public function test_classified_game_alias_lifecycle_never_adds_public_search_results(): void
    {
        $owner = ArchiveFixtures::account('qa-alias-lifecycle-owner','owner');
        $this->grant('owner','admin-games');
        $member = ArchiveFixtures::account('qa-alias-lifecycle-member');
        $admin = ArchiveFixtures::account('qa-alias-lifecycle-admin','admin');
        $game = ArchiveFixtures::game($owner)['game'];
        DB::table('games')->where('id',$game)->update(['internal_qa'=>1,'title'=>'Classified synthetic alias game']);
        $url = '/archive-aliases/game/'.$game;
        $alias = 'Zalvord Historical Alias';
        $this->actingAs($owner)->post($url,['action'=>'create','name'=>$alias,'source_note'=>'Synthetic private evidence'])->assertRedirect($url);
        $id = DB::table('game_aliases')->where('game_id',$game)->value('id');
        $revision = fn () => DB::table('alias_audit')->where('kind','game')->where('alias_id',$id)->max('id');
        $this->post($url,['action'=>'publish','alias_id'=>$id,'revision'=>$revision()])->assertRedirect($url);
        $this->assertNotNull(DB::table('game_aliases')->where('id',$id)->value('published_at'));
        foreach ([null,$member,$admin,$owner] as $actor) {
            if ($actor) $this->actingAs($actor); else auth()->logout();
            foreach ([$alias,'Zalvrod Historical Alias'] as $term) {
                $this->getJson('/ac_search_new/'.rawurlencode($term).'?category=games')->assertOk()->assertExactJson([]);
                $this->get('/search/relevance/asc/'.rawurlencode($term))->assertOk()->assertDontSee('Classified synthetic alias game');
            }
        }
        $this->actingAs($owner)->post($url,['action'=>'revoke','alias_id'=>$id,'revision'=>$revision()])->assertRedirect($url);
        $this->assertNull(DB::table('game_aliases')->where('id',$id)->value('published_at'));
        $this->assertSame(['create','publish','revoke'],DB::table('alias_audit')->where('kind','game')->where('alias_id',$id)->orderBy('id')->pluck('action')->all());
    }

    public function test_private_curation_and_public_search_lifecycle(): void
    {
        $admin = ArchiveFixtures::account('alias-admin','alias-moderator');
        $this->grant('alias-moderator','admin-games');
        $member = ArchiveFixtures::account('alias-member');
        $editor = ArchiveFixtures::account('alias-editor','alias-editor');
        $this->grant('alias-editor','create-games');
        $banned = ArchiveFixtures::account('alias-banned','alias-moderator',true);
        $game = ArchiveFixtures::game($member)['game'];
        $other = ArchiveFixtures::game($editor)['game'];
        $nsfw = ArchiveFixtures::game($member,true)['game'];
        $developer = DB::table('developer')->insertGetId(['name'=>'Fixture Studio','short'=>'','website_url'=>'','user_id'=>$member->id]);
        DB::table('games_developer')->insert(['game_id'=>$game,'developer_id'=>$developer,'user_id'=>$member->id]);
        $draft = ['action'=>'create','name'=>'Fixture historical title','source_note'=>'Internal fixture evidence <script>no</script>'];
        $url = '/archive-aliases/game/'.$game;
        $devUrl = '/archive-aliases/developer/'.$developer;
        $this->get($url)->assertRedirect();
        $this->postJson($url,$draft)->assertUnauthorized();
        foreach ([$member,$editor,$banned] as $user) {
            $this->actingAs($user)->getJson($url)->assertForbidden();
            $this->postJson($url,$draft)->assertForbidden();
        }
        $this->actingAs($admin)->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private')->assertSee('data-alias-create',false);
        $this->get('/archive-aliases/game/'.$nsfw)->assertNotFound();
        $this->get('/games/'.$game)->assertOk()->assertSee(route('archive-aliases.index',['game',$game]));
        $this->get('/developer/'.$developer)->assertOk()->assertSee(route('archive-aliases.index',['developer',$developer]));
        $this->postJson($url,['action'=>'create','name'=>'Fixture historical title'])->assertUnprocessable();
        $this->postJson($url,['action'=>'create','name'=>'Synthetic Public Game','source_note'=>'Fixture'])->assertUnprocessable();
        $this->post($url,$draft)->assertRedirect($url);
        $this->postJson($url,$draft)->assertUnprocessable();
        $id=DB::table('game_aliases')->where('game_id',$game)->value('id');
        $rev=fn()=>DB::table('alias_audit')->where('kind','game')->where('alias_id',$id)->max('id');
        $first=$rev();
        $this->get($url)->assertOk()->assertSee('Internal fixture evidence &lt;script&gt;no&lt;/script&gt;',false);
        $this->getJson('/ac_search_new/Fixture%20historical%20title?category=games')->assertExactJson([]);
        $this->postJson('/archive-aliases/game/'.$other,['action'=>'publish','alias_id'=>$id,'revision'=>$first])->assertNotFound();
        $this->post($url,['action'=>'publish','alias_id'=>$id,'revision'=>$first])->assertRedirect($url);
        $this->postJson($url,['action'=>'revoke','alias_id'=>$id,'revision'=>$first])->assertStatus(409);
        $this->getJson('/ac_search_new/Fixture%20historical%20title?category=games')->assertJsonCount(1)->assertJsonPath('0.id',$game)->assertDontSee('Internal fixture evidence');
        $this->get('/search/relevance/asc/Fixture%20historical%20title')->assertOk()->assertDontSee('Internal fixture evidence');
        $this->post($url,['action'=>'edit','alias_id'=>$id,'revision'=>$rev(),'name'=>'Fixture renamed title','source_note'=>'Updated fixture source'])->assertRedirect();
        $this->getJson('/ac_search_new/Fixture%20renamed%20title?category=games')->assertExactJson([]);
        $this->post($url,['action'=>'publish','alias_id'=>$id,'revision'=>$rev()])->assertRedirect();
        $this->post($url,['action'=>'revoke','alias_id'=>$id,'revision'=>$rev()])->assertRedirect();
        $this->getJson('/ac_search_new/Fixture%20renamed%20title?category=games')->assertExactJson([]);
        $this->assertSame(['create','publish','edit','publish','revoke'],DB::table('alias_audit')->where('kind','game')->orderBy('id')->pluck('action')->all());
        $this->assertSame(5,DB::table('alias_audit')->where('actor_id',$admin->id)->count());
        $this->post($devUrl,['action'=>'create','name'=>'Fixture historic team','source_note'=>'Synthetic release credits'])->assertRedirect($devUrl);
        $devAlias=DB::table('developer_aliases')->where('developer_id',$developer)->value('id');
        $devRev=DB::table('alias_audit')->where('kind','developer')->where('alias_id',$devAlias)->max('id');
        $this->post($devUrl,['action'=>'publish','alias_id'=>$devAlias,'revision'=>$devRev])->assertRedirect();
        $this->getJson('/ac_search_new/Fixture%20historic%20team?category=developers')->assertJsonPath('0.id',$developer);
        $this->getJson('/ac_search_new/Fixture%20historic%20team?category=games')->assertJsonPath('0.id',$game);
        DB::table('games_developer')->where('developer_id',$developer)->update(['deleted_at'=>now()]);
        $this->get($devUrl)->assertNotFound();
        $this->getJson('/ac_search_new/Fixture%20historic%20team?category=all')->assertExactJson([]);
        $this->actingAs($member)->get('/games/'.$game)->assertOk()->assertDontSee(route('archive-aliases.index',['game',$game]));
        $this->getJson($url)->assertForbidden();
    }
}
