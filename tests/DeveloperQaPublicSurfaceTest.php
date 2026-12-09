<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class DeveloperQaPublicSurfaceTest extends TestCase
{
    use RefreshDatabase;

    private function grant($user, string $permission): void
    {
        $permissionId = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
        $roleId = DB::table('user_role_user')->where('user_id', $user->id)->value('role_id');
        DB::table('user_permission_role')->insertOrIgnore([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
    }

    private function fixture(): array
    {
        $creator = ArchiveFixtures::account('developer-qa-surface-creator');
        $game = ArchiveFixtures::game($creator);
        $public = DB::table('developer')->insertGetId([
            'name' => 'Public Surface Studio', 'short' => '', 'website_url' => '', 'user_id' => $creator->id,
        ]);
        $qa = DB::table('developer')->insertGetId([
            'name' => 'Private Surface Studio', 'short' => '', 'website_url' => '',
            'user_id' => $creator->id, 'internal_qa' => 1,
        ]);
        foreach ([$public, $qa] as $developer) {
            DB::table('games_developer')->insert([
                'game_id' => $game['game'], 'developer_id' => $developer, 'user_id' => $creator->id,
            ]);
        }
        DB::table('developer_aliases')->insert([
            'developer_id' => $qa, 'name' => 'Private Surface Alias',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$game['game'], $public, $qa];
    }

    public function test_public_game_details_and_all_game_list_and_detail_apis_filter_internal_developer_names(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-surface-member');
        $admin = ArchiveFixtures::account('developer-qa-surface-admin', 'admin');
        $owner = ArchiveFixtures::account('developer-qa-surface-owner', 'owner');

        $cases = [
            [null, false],
            [$member, false],
            [$admin, true],
            [$owner, true],
        ];

        foreach ($cases as [$actor, $canSeeQa]) {
            if ($actor) {
                $this->actingAs($actor);
            } else {
                auth()->logout();
            }

            $detail = $this->get('/games/'.$game)->assertOk();
            $detail->assertSee('Public Surface Studio')->assertDontSee('Private Surface Studio');

            foreach ([
                '/api/games',
                '/api/v3/games',
                '/api/client/games/0',
            ] as $path) {
                $response = $this->getJson($path)->assertOk()->assertSee('Public Surface Studio');
                $response->assertDontSee('Private Surface Studio');
            }

            foreach ([
                '/api/games/'.$game,
                '/api/v3/games/'.$game,
            ] as $path) {
                $response = $this->getJson($path)->assertOk()->assertSee('Public Surface Studio');
                $response->assertDontSee('Private Surface Studio');
            }
        }

        $this->assertDatabaseHas('games_developer', ['game_id' => $game, 'developer_id' => $qa]);
        $this->assertDatabaseHas('developer', ['id' => $qa, 'internal_qa' => 1]);
    }

    public function test_legacy_tako_and_developer_api_recheck_relations_and_never_serialize_private_account_fields(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $creator = DB::table('developer')->where('id',$public)->value('user_id');
        $deleted = DB::table('developer')->insertGetId([
            'name'=>'Deleted Surface Studio','short'=>'','website_url'=>'','user_id'=>$creator,'deleted_at'=>now(),
        ]);
        $withdrawn = DB::table('developer')->insertGetId([
            'name'=>'Withdrawn Surface Studio','short'=>'','website_url'=>'','user_id'=>$creator,
        ]);
        foreach ([$deleted,$withdrawn] as $developer) {
            DB::table('games_developer')->insert([
                'game_id'=>$game,'developer_id'=>$developer,'user_id'=>$creator,
                'deleted_at'=>$developer===$withdrawn ? now() : null,
            ]);
        }
        // Put a hidden relation first to catch the scalar lookup selecting it.
        $relation = DB::table('games_developer')->where('game_id',$game)->where('developer_id',$public)->first();
        DB::table('games_developer')->where('id',$relation->id)->delete();
        $row = (array)$relation;
        unset($row['id']);
        DB::table('games_developer')->insert($row);
        $member = ArchiveFixtures::account('tako-surface-member');
        $admin = ArchiveFixtures::account('tako-surface-admin','admin');
        $owner = ArchiveFixtures::account('tako-surface-owner','owner');
        $restricted = ArchiveFixtures::game($owner,true);
        $banned = ArchiveFixtures::game($owner);
        $internal = ArchiveFixtures::game($owner);
        $deletedGame = ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$banned['game'])->update(['is_banned'=>1]);
        DB::table('games')->where('id',$internal['game'])->update(['internal_qa'=>1]);
        DB::table('games')->where('id',$deletedGame['game'])->update(['deleted_at'=>now()]);
        $file = DB::table('games_files')->where('game_id',$game)->sole();
        $row = (array)$file;
        unset($row['id']);
        $forbiddenFile = DB::table('games_files')->insertGetId(array_replace($row,[
            'filename'=>'fixtures/forbidden.zip','forbidden'=>1,
        ]));
        $withdrawnFile = DB::table('games_files')->insertGetId(array_replace($row,[
            'filename'=>'fixtures/withdrawn.zip','deleted_at'=>now(),
        ]));
        $hiddenGames = [$restricted['game'],$banned['game'],$internal['game'],$deletedGame['game']];
        $hiddenFiles = [$restricted['file'],$banned['file'],$internal['file'],$deletedGame['file'],$forbiddenFile,$withdrawnFile];
        DB::table('user_settings')->whereIn('user_id',[$admin->id,$owner->id])->update(['show_nsfw'=>1]);
        foreach ([null,$member,$admin->fresh(),$owner->fresh()] as $actor) {
            if ($actor) $this->actingAs($actor); else auth()->logout();
            $response = $this->getJson('/api/tako/filelist2',['If-None-Match'=>'*'])->assertOk()
                ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag');
            $games = collect($response->json());
            foreach ($hiddenGames as $hiddenGame) $this->assertNotContains($hiddenGame,$games->pluck('id')->all());
            $item = $games->firstWhere('id',$game);
            $this->assertSame([$file->id],array_column($item['gamefiles'],'id'));
            $this->assertSame([$public],array_column($item['developers'],'developer_id'));
            $developer = $item['developers'][0]['developer'];
            $this->assertSame('Public Surface Studio',$developer['name']);
            $this->assertSame(['id','name'],array_keys($developer['user']));
            foreach (['Private Surface Studio','Deleted Surface Studio','Withdrawn Surface Studio'] as $name) {
                $response->assertDontSee($name);
            }
            $this->get('/api/tako/dev/'.$game)->assertOk()->assertHeader('Cache-Control','no-store, private')
                ->assertContent('Public Surface Studio');
            $this->getJson('/api/developer/'.$withdrawn)->assertOk()->assertExactJson([])
                ->assertHeader('Cache-Control','no-store, private');
            $this->getJson('/api/developer/'.$public)->assertOk()->assertJsonPath('0.id',$game);
            $files = $this->getJson('/api/tako/filelist',['If-None-Match'=>'*'])->assertOk()
                ->assertHeader('Cache-Control','no-store, private')->assertHeaderMissing('ETag')->json();
            $this->assertContains($file->id,array_column($files,'id'));
            foreach ($hiddenFiles as $hiddenFile) $this->assertNotContains($hiddenFile,array_column($files,'id'));
        }
        DB::table('games_developer')->where('game_id',$game)->where('developer_id',$public)->update(['deleted_at'=>now()]);
        $response = $this->getJson('/api/tako/filelist2')->assertOk();
        $this->assertSame([],collect($response->json())->firstWhere('id',$game)['developers']);
        // Laravel's existing response()->json(null) serializes as [].
        $this->getJson('/api/tako/dev/'.$game)->assertOk()->assertExactJson([]);
        $this->getJson('/api/developer/'.$public)->assertOk()->assertExactJson([]);
        DB::table('games')->where('id',$game)->update(['internal_qa'=>1]);
        $this->getJson('/api/tako/dev/'.$game)->assertNotFound()->assertHeader('Cache-Control','no-store, private');
        $this->getJson('/api/tako/filelist2')->assertOk()->assertJsonMissing(['id'=>$game,'title'=>'Synthetic Public Game']);
        $this->assertDatabaseHas('games_developer',['game_id'=>$game,'developer_id'=>$qa]);
    }

    public function test_developer_alias_search_and_management_follow_visibility_and_owner_only_curation(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-alias-member');
        $admin = ArchiveFixtures::account('developer-qa-alias-admin', 'admin');
        $owner = ArchiveFixtures::account('developer-qa-alias-owner', 'owner');
        $this->grant($admin, 'admin-games');
        $this->grant($owner, 'admin-games');
        $url = '/archive-aliases/developer/'.$qa;
        auth()->logout();
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')->assertOk()->assertExactJson([]);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')->assertOk()->assertExactJson([]);
        foreach (['Private Surface Studio','Privat Surface Studio'] as $term) {
            $this->getJson('/ac_search_new/'.rawurlencode($term).'?category=games')->assertOk()->assertExactJson([]);
        }
        $this->get($url)->assertNotFound();
        $this->postJson($url, ['action' => 'create', 'name' => 'Guest blocked alias', 'source_note' => 'Fixture'])->assertNotFound();

        foreach ([$member] as $actor) {
            if ($actor) $this->actingAs($actor);
            else auth()->logout();

            $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')->assertOk()->assertExactJson([]);
            $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')->assertOk()->assertExactJson([]);
            if ($actor) {
                $this->get($url)->assertNotFound();
                $this->postJson($url, ['action' => 'create', 'name' => 'Blocked alias', 'source_note' => 'Fixture'])->assertNotFound();
            }
        }

        $this->actingAs($admin);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')->assertOk()
            ->assertExactJson([]);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')->assertOk()->assertExactJson([]);
        $this->get($url)->assertNotFound();
        $this->postJson($url, ['action' => 'create', 'name' => 'Blocked alias', 'source_note' => 'Fixture'])->assertNotFound();

        $this->actingAs($owner);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=developers')
            ->assertOk()->assertExactJson([]);
        $this->getJson('/ac_search_new/Private%20Surface%20Alias?category=games')
            ->assertOk()->assertExactJson([]);
        $this->get($url)->assertOk()->assertSee('Private Surface Alias');
        $this->assertDatabaseHas('developer_aliases', ['developer_id' => $qa, 'name' => 'Private Surface Alias']);
    }

    public function test_game_editor_assignment_autocomplete_and_existing_relation_are_owner_only_for_internal_developers(): void
    {
        [$game, $public, $qa] = $this->fixture();
        $member = ArchiveFixtures::account('developer-qa-editor-member');
        $admin = ArchiveFixtures::account('developer-qa-editor-admin', 'admin');
        $owner = ArchiveFixtures::account('developer-qa-editor-owner', 'owner');
        foreach ([$member, $admin, $owner] as $user) $this->grant($user, 'create-games');

        foreach ([null, $member, $admin] as $actor) {
            if ($actor) $this->actingAs($actor);
            else auth()->logout();

            $this->getJson('/ac_developer/Private')->assertOk()->assertJsonMissing(['id' => $qa]);
            if ($actor) {
                $this->get('/games/'.$game.'/edit')->assertOk()->assertDontSee('Private Surface Studio');
                $this->post('/games/'.$game.'/developer', ['developer' => 'Private Surface Studio'])->assertNotFound();
            }
        }

        $this->actingAs($owner);
        $this->getJson('/ac_developer/Private')->assertOk()->assertJsonFragment(['id' => $qa, 'value' => 'Private Surface Studio']);
        $this->get('/games/'.$game.'/edit')->assertOk()->assertSee('Private Surface Studio');
        $this->post('/games/'.$game.'/developer', ['developer' => 'Private Surface Studio'])->assertRedirect();
        $this->assertDatabaseHas('games_developer', ['game_id' => $game, 'developer_id' => $qa]);
    }
}
