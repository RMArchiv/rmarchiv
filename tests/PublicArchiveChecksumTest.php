<?php

declare(strict_types=1);

namespace Tests;

use App\Models\GamesFile;
use App\Services\ArchiveFixity;
use App\Services\PublicArchiveChecksum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

final class PublicArchiveChecksumTest extends TestCase
{
    use RefreshDatabase;

    private function grantEditor(): void
    {
        $permission=DB::table('user_permissions')->where('name','create-games')->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>'create-games']);
        DB::table('user_permission_role')->insertOrIgnore([
            'permission_id'=>$permission,'role_id'=>DB::table('user_roles')->where('name','owner')->value('id'),
        ]);
    }

    private function file($owner, string $label, bool $match = true, bool $nsfw = false): array
    {
        $entry = ArchiveFixtures::game($owner, $nsfw);
        $name = 'games/checksum-'.$entry['file'].'.zip';
        $bytes = ArchiveFixtures::zipBytes('Synthetic checksum '.$label);
        Storage::disk('local')->put($name, $bytes);
        DB::table('games_files')->where('id', $entry['file'])->update(['filename'=>$name,'filesize'=>strlen($bytes)]);
        $entry += ['name'=>$name, 'hash'=>hash('sha256',$bytes)];
        $this->check($entry, 'reference');
        if ($match) $this->check($entry, 'matched');
        return $entry;
    }

    private function check(array $entry, string $expected): void
    {
        config(['preservation.fixity_enabled'=>true]);
        $receipt=app(ArchiveFixity::class)->check($entry['file'],(string) Str::uuid());
        self::assertSame($expected,$receipt['status']);
    }

    private function surfaces(array $entry, ?string $hash): void
    {
        $game=$entry['game'];
        $file=$entry['file'];
        $web=$this->get('/games/'.$game)->assertOk()->assertHeader('Cache-Control','no-store, private');
        $date=null;
        if ($hash!==null) {
            $last=DB::table('archive_file_checks')->where('gamefile_id',$file)->orderByDesc('id')->first();
            $date=Carbon::parse($last->checked_at,config('app.timezone'))->toIso8601String();
            $web->assertSee($hash)->assertSee('data-checksum-copy-panel',false)
                ->assertSee('datetime="'.$date.'"',false)->assertSee('data-share-copy',false);
        } else {
            $web->assertDontSee($entry['hash'])->assertDontSee('data-checksum-copy-panel',false);
        }
        foreach ([
            '/api/v3/games/'.$game => 'data.gamefiles.0',
            '/api/v3/games/'.$game.'/gamefiles' => 'data.0',
            '/api/games/'.$game => 'game.gamefiles.'.$file,
        ] as $route=>$key) {
            $response=$this->getJson($route)->assertOk()->assertHeader('Cache-Control','no-store, private');
            $response->assertJsonPath($key.'.sha256',$hash)->assertJsonPath($key.'.checksum_checked_at',$date);
            self::assertArrayNotHasKey('snapshot',$response->json($key));
            self::assertArrayNotHasKey('request_key',$response->json($key));
            self::assertArrayNotHasKey('filename',$response->json($key));
            if ($hash===null) $response->assertDontSee($entry['hash']);
        }
    }

    public function test_guest_member_and_owner_see_same_public_match_and_no_internal_receipt(): void
    {
        $owner=ArchiveFixtures::account('checksum-owner','owner');
        $member=ArchiveFixtures::account('checksum-member');
        $this->grantEditor();
        $entry=$this->file($owner,'public');
        $this->surfaces($entry,$entry['hash']);
        $this->actingAs($member);
        $this->surfaces($entry,$entry['hash']);
        $this->actingAs($owner);
        $this->surfaces($entry,$entry['hash']);
        $this->get('/games/'.$entry['game'].'/gamefiles')->assertOk()->assertSee($entry['hash'])
            ->assertHeader('Cache-Control','no-store, private');
        // Client's incremental game-metadata response must not carry a stale file hash.
        $this->getJson('/api/client/games/0')->assertOk()->assertDontSee($entry['hash']);
        $this->get('/preservation/games/'.$entry['game'])->assertOk()->assertDontSee($entry['hash']);
        self::assertSame(2,DB::table('archive_file_checks')->count());
        self::assertSame(0,(int)DB::table('games_files')->where('id',$entry['file'])->value('downloadcount'));
    }

    public function test_unchecked_reference_failed_stale_missing_and_rollback_flag_hide_both_fields(): void
    {
        $owner=ArchiveFixtures::account('checksum-failure-owner','owner');
        $entry=$this->file($owner,'reference',false);
        $this->surfaces($entry,null);
        $this->check($entry,'matched');
        $this->surfaces($entry,$entry['hash']);
        config(['preservation.public_checksums_enabled'=>false]);
        $this->surfaces($entry,null);
        // A conditional API request must not revive the old public response.
        foreach (['/api/games/'.$entry['game'],'/api/v3/games/'.$entry['game'],'/api/v3/games/'.$entry['game'].'/gamefiles'] as $url) {
            $this->getJson($url,['If-None-Match'=>'*'])->assertOk()
                ->assertHeader('Cache-Control','no-store, private')->assertDontSee($entry['hash']);
        }
        config(['preservation.public_checksums_enabled'=>true]);
        Storage::disk('local')->put($entry['name'],'changed synthetic bytes');
        $this->surfaces($entry,null);
        $this->check($entry,'mismatch');
        $this->surfaces($entry,null);
        Storage::disk('local')->delete($entry['name']);
        $this->check($entry,'missing');
        $this->surfaces($entry,null);
        $unchecked=ArchiveFixtures::game($owner)+['hash'=>str_repeat('f',64)];
        $this->surfaces($unchecked,null);
    }

    public function test_revocation_is_immediate_even_for_owner_and_preloaded_file_models(): void
    {
        $owner=ArchiveFixtures::account('checksum-revoke-owner','owner');
        $member=ArchiveFixtures::account('checksum-revoke-member');
        $this->grantEditor();
        $entry=$this->file($owner,'revocable');
        $file=GamesFile::findOrFail($entry['file']);
        $service=app(PublicArchiveChecksum::class);
        $this->actingAs($owner);
        $this->surfaces($entry,$entry['hash']);
        foreach ([
            ['forbidden'=>1],
            ['forbidden'=>0,'deleted_at'=>now()],
        ] as $fields) {
            DB::table('games_files')->where('id',$file->id)->update($fields);
            self::assertSame([],$service->forFiles([$file],$owner));
            $this->get('/games/'.$entry['game'])->assertOk()->assertDontSee($entry['hash']);
            $this->get('/games/'.$entry['game'].'/gamefiles')->assertOk()->assertDontSee($entry['hash']);
            foreach (['/api/games/'.$entry['game'],'/api/v3/games/'.$entry['game'],'/api/v3/games/'.$entry['game'].'/gamefiles'] as $url) {
                $this->getJson($url)->assertOk()->assertDontSee($entry['hash']);
            }
        }
        DB::table('games_files')->where('id',$file->id)->update(['deleted_at'=>null,'forbidden'=>0]);
        $this->surfaces($entry,$entry['hash']);
        foreach (['internal_qa'=>1,'nsfw'=>1,'is_banned'=>1] as $key=>$value) {
            DB::table('games')->where('id',$entry['game'])->update([$key=>$value]);
            self::assertSame([],$service->forFiles([$file],$owner));
            foreach (['/api/games/'.$entry['game'],'/api/v3/games/'.$entry['game'],'/api/v3/games/'.$entry['game'].'/gamefiles'] as $url) {
                $this->getJson($url)->assertNotFound()->assertDontSee($entry['hash']);
            }
            if ($key==='internal_qa') {
                $this->get('/games/'.$entry['game'])->assertOk()->assertDontSee($entry['hash']);
                $this->get('/games/'.$entry['game'].'/gamefiles')->assertOk()->assertDontSee($entry['hash']);
                foreach ([null,$member] as $actor) {
                    if ($actor) $this->actingAs($actor);
                    else \Illuminate\Support\Facades\Auth::logout();
                    $this->get('/games/'.$entry['game'])->assertNotFound()->assertDontSee($entry['hash']);
                    $this->getJson('/api/v3/games/'.$entry['game'].'/gamefiles')->assertNotFound()->assertDontSee($entry['hash']);
                }
                $this->actingAs($owner);
            }
            DB::table('games')->where('id',$entry['game'])->update([$key=>0]);
        }
        DB::table('games')->where('id',$entry['game'])->update(['nsfw'=>1]);
        $this->post('/user_settings/nsfw',['show_nsfw'=>1])->assertRedirect();
        $this->get('/games/'.$entry['game'])->assertOk()->assertDontSee($entry['hash']);
        DB::table('games')->where('id',$entry['game'])->update(['nsfw'=>0,'title'=>'RMArchiv-QA-TEST unclassified synthetic']);
        $this->surfaces($entry,null);
        DB::table('games')->where('id',$entry['game'])->update(['title'=>'Synthetic public fixture']);
        DB::table('games_files')->where('id',$file->id)->update(['release_version'=>'RMArchiv-QA-TEST unclassified file']);
        $this->surfaces($entry,null);
    }

    public function test_latest_failure_never_falls_back_to_old_success_even_if_original_bytes_return(): void
    {
        $owner=ArchiveFixtures::account('checksum-latest-owner','owner');
        $entry=$this->file($owner,'latest');
        $original=Storage::disk('local')->get($entry['name']);
        Storage::disk('local')->put($entry['name'],'changed synthetic bytes');
        $this->check($entry,'mismatch');
        Storage::disk('local')->put($entry['name'],$original);
        $this->surfaces($entry,null);
        $this->check($entry,'matched');
        $this->surfaces($entry,$entry['hash']);
    }
}
