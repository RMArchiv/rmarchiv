<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class ArchiveLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $admin = ArchiveFixtures::account('lifecycle-admin', 'admin');
        $member = ArchiveFixtures::account('lifecycle-member', 'editor');
        $banned = ArchiveFixtures::account('lifecycle-banned', 'admin', true);
        $other = ArchiveFixtures::account('lifecycle-other', 'editor');
        foreach (['admin-games','create-games'] as $name) {
            $permission = DB::table('user_permissions')->insertGetId(['name'=>$name]);
            DB::table('user_permission_role')->insert(['role_id'=>DB::table('user_roles')->where('name','admin')->value('id'),'permission_id'=>$permission]);
            if ($name === 'create-games') {
                DB::table('user_permission_role')->insert(['role_id'=>DB::table('user_roles')->where('name','editor')->value('id'),'permission_id'=>$permission]);
            }
        }
        $game = ArchiveFixtures::game($member);
        $foreign = ArchiveFixtures::game($other);
        $bytes = ArchiveFixtures::zipBytes('preserved original');
        $path = 'games/lifecycle-fixture.zip';
        Storage::disk('local')->put($path,$bytes);
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>$path,'filesize'=>strlen($bytes)]);
        return [$admin,$member,$other,$banned,$game,$foreign,$path,$bytes];
    }

    private function enforceCsrf(): void
    {
        $this->app->instance(VerifyCsrfToken::class, new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });
    }

    public function test_withdrawal_preserves_bytes_relations_and_owner_save_export(): void
    {
        [$admin,$member,$other,$banned,$game,$foreign,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $base = '/games/'.$game['game'].'/gamefiles';
        $withdraw = $base.'/delete/'.$id;
        $restore = $base.'/restore/'.$id;
        $token = ['_token'=>'fixture-csrf-token'];
        $save = ArchiveFixtures::savegame($member,$id);
        $digest = sha1('synthetic player member');
        Storage::disk('local')->put('games_hashed/'.substr($digest,0,2).'/'.$digest,'synthetic player member');
        $hash = DB::table('player_file_hashes')->insertGetId(['filehash'=>$digest,'supported'=>1,'description'=>'Fixture']);
        DB::table('player_file_gamefile_rel')->insert(['gamefile_id'=>$id,'file_hash_id'=>$hash,'orig_filename'=>'RPG_RT.ldb']);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$id,'key'=>'fixture','value'=>'fixture','filename'=>'fixture.txt']);
        $secret = str_repeat('synthetic-fixture-',3);
        config(['services.backup_download.token'=>$secret]);
        $this->actingAs($admin)->withSession($token);
        $this->enforceCsrf();
        foreach ([$withdraw,$restore] as $url) {
            $this->get($url)->assertStatus(405);
            $this->head($url)->assertStatus(405);
            $this->postJson($url)->assertStatus(419);
        }
        $this->get($base)->assertOk()->assertSee('action="'.url($withdraw).'"',false)->assertDontSee('action="'.url($restore).'"',false);
        $this->actingAs($member)->postJson($withdraw,$token)->assertForbidden();
        $this->actingAs($banned)->postJson($withdraw,$token)->assertForbidden();
        $this->actingAs($admin)->postJson('/games/'.$foreign['game'].'/gamefiles/delete/'.$id,$token)->assertNotFound();
        $this->post($withdraw,$token)->assertRedirect($base);
        $this->assertSoftDeleted('games_files',['id'=>$id]);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertDatabaseHas('activity_log',['log_name'=>'archive','description'=>'archive-withdrawn','subject_type'=>GamesFile::class,'subject_id'=>$id,'causer_type'=>User::class,'causer_id'=>$admin->id]);
        $this->assertDatabaseHas('player_indexjson',['gamefile_id'=>$id]);
        $this->assertDatabaseHas('player_file_gamefile_rel',['gamefile_id'=>$id,'file_hash_id'=>$hash]);
        $this->assertDatabaseHas('games_savegames',['id'=>$save,'save_data'=>'synthetic-save-data']);
        $this->get($base)->assertOk()->assertSee('action="'.url($restore).'"',false)->assertDontSee('action="'.url($withdraw).'"',false)
            ->assertSee('data-archive-withdrawn="'.$id.'"',false)->assertSee('<time datetime="',false)
            ->assertDontSee('data-archive-active="'.$id.'"',false);
        $this->postJson($withdraw,$token)->assertNotFound();
        $this->getJson('/games/download/'.$id.'/'.time())->assertNotFound();
        $this->getJson('/easyrpg/download/'.$digest)->assertNotFound();
        $this->getJson('/player/'.$id.'/games/default/index.json')->assertNotFound();
        $this->getJson('/playermv/'.$id.'/play')->assertNotFound();
        $this->postJson('/tako/downlbla',['id'=>$id],['Authorization'=>'Bearer '.$secret])->assertNotFound();
        $this->getJson('/savegames/'.$id)->assertNotFound();

        $this->actingAs($member)->get($base)->assertOk()->assertDontSee('action="'.url($restore).'"',false);
        $this->postJson($restore,$token)->assertForbidden();
        $this->get('/savegames/manager')->assertOk()->assertSee('/savegames/manager/game/'.$id);
        $this->get('/savegames/manager/game/'.$id)->assertOk()->assertSee('/savegames/manager/save/'.$save.'/download')->assertDontSee('savegame-upload');
        $this->get('/savegames/manager/save/'.$save.'/download')->assertOk()->assertContent('synthetic-save-data');
        $this->actingAs($other)->getJson('/savegames/manager/game/'.$id)->assertNotFound();
        $this->getJson('/savegames/manager/save/'.$save.'/download')->assertNotFound();

        $this->actingAs($admin)->postJson('/games/'.$foreign['game'].'/gamefiles/restore/'.$id,$token)->assertNotFound();
        $this->post($restore,$token)->assertRedirect($base);
        $this->assertNotSoftDeleted('games_files',['id'=>$id]);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertDatabaseHas('activity_log',['description'=>'archive-restored','subject_id'=>$id,'causer_id'=>$admin->id]);
        $this->get('/easyrpg/download/'.$digest)->assertOk();
        $this->head('/games/download/'.$id.'/'.time())->assertOk();
        $this->postJson($restore,$token)->assertNotFound();
    }

    public function test_restore_never_clears_a_block_or_restores_missing_originals(): void
    {
        [$admin, , , ,$game,,$path,$bytes] = $this->fixture();
        $id = $game['file'];
        $base = '/games/'.$game['game'].'/gamefiles';
        $withdraw = $base.'/delete/'.$id;
        $restore = $base.'/restore/'.$id;
        $this->actingAs($admin);
        DB::table('games_files')->where('id',$id)->update(['forbidden'=>1,'reason'=>'Fixture restriction']);
        $this->post($withdraw)->assertRedirect();
        $this->postJson('/games/restoregamefile/'.$id)->assertNotFound();
        $disk = Storage::disk('local');
        $disk->delete($path);
        $this->get($base)->assertOk()->assertDontSee('action="'.url($restore).'"',false)
            ->assertSee('data-archive-restore-unavailable',false)->assertSee('data-archive-still-blocked',false);
        $this->postJson($restore)->assertConflict();
        $disk->put('outside-fixture.zip',$bytes);
        symlink($disk->path('outside-fixture.zip'),$disk->path($path));
        $this->postJson($restore)->assertConflict();
        $this->assertSoftDeleted('games_files',['id'=>$id]);
        $this->assertDatabaseMissing('activity_log',['description'=>'archive-restored','subject_id'=>$id]);
        unlink($disk->path($path));
        $disk->put($path,$bytes);
        $this->post($restore)->assertRedirect();
        $this->assertDatabaseHas('games_files',['id'=>$id,'deleted_at'=>null,'forbidden'=>1,'reason'=>'Fixture restriction']);
        $this->getJson('/games/download/'.$id.'/'.time())->assertForbidden();
    }

    public function test_failed_withdrawal_does_not_remove_original_or_write_audit(): void
    {
        [$admin, , , ,$game,,$path,$bytes] = $this->fixture();
        $this->actingAs($admin);
        GamesFile::deleted(fn () => throw new \RuntimeException('synthetic post-delete failure'));
        $this->postJson('/games/'.$game['game'].'/gamefiles/delete/'.$game['file'])->assertStatus(500);
        $this->assertNotSoftDeleted('games_files',['id'=>$game['file']]);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertDatabaseMissing('activity_log',['description'=>'archive-withdrawn','subject_id'=>$game['file']]);
    }

    public function test_failed_restoration_preserves_withdrawal_original_and_audit(): void
    {
        [$admin, , , ,$game,,$path,$bytes] = $this->fixture();
        $this->actingAs($admin);
        $base='/games/'.$game['game'].'/gamefiles';
        $id=$game['file'];
        $this->post($base.'/delete/'.$id)->assertRedirect();
        $original=DB::table('games_files')->where('id',$id)->first();
        GamesFile::restored(fn () => throw new \RuntimeException('synthetic post-restore failure'));
        $this->postJson($base.'/restore/'.$id)->assertStatus(500);
        $this->assertSame((array)$original,(array)DB::table('games_files')->where('id',$id)->first());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertDatabaseHas('activity_log',['description'=>'archive-withdrawn','subject_id'=>$id]);
        $this->assertDatabaseMissing('activity_log',['description'=>'archive-restored','subject_id'=>$id]);
    }

    public function test_legacy_converter_is_disabled_without_touching_original(): void
    {
        [$admin, , , ,$game,,$path,$bytes] = $this->fixture();
        DB::table('games_files')->where('id',$game['file'])->update(['extension'=>'rar']);
        $this->artisan('player:rar2zip')->assertExitCode(1);
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertDatabaseHas('games_files',['id'=>$game['file'],'extension'=>'rar','filename'=>$path]);
    }
}
