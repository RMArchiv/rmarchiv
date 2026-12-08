<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerReadCapacity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class PlayerReadCapacityTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = ArchiveFixtures::account('player-capacity-fixture');
        $game = ArchiveFixtures::game($user);
        $disk = Storage::disk('local');
        $disk->put('games/fixture.zip', ArchiveFixtures::zipBytes('synthetic player member'));
        DB::table('games_files')->where('id',$game['file'])->update(['filename'=>'games/fixture.zip']);
        $id = DB::table('player_indexjson')->insertGetId([
            'gamefile_id'=>$game['file'], 'key'=>'picture\\/fixture', 'value'=>'picture\\/fixture.png', 'filename'=>'fixture.txt',
        ]);
        return [$user,$game['file'],$id];
    }

    private function markBudgetEligible(int $file, int $user): void
    {
        DB::table('makers')->insertOrIgnore([
            'id'=>2, 'title'=>'Synthetic engine', 'short'=>'fixture', 'website_url'=>'',
            'user_id'=>$user, 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        DB::table('games')->where('id', DB::table('games_files')->where('id',$file)->value('game_id'))
            ->update(['maker_id'=>2]);
    }

    private function assess(int $after, int $limit = 1, int $exit = 0): array
    {
        $this->assertSame($exit, Artisan::call('player:assess-index-budget', ['--after'=>(string) $after, '--limit'=>(string) $limit]));
        return json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_read_only_index_budget_cursor_and_exclusions(): void
    {
        [$user,$file,$entry] = $this->fixture();
        $this->markBudgetEligible($file,$user->id);
        $next = ArchiveFixtures::game($user);
        $this->markBudgetEligible($next['file'],$user->id);
        $restricted = ArchiveFixtures::game($user, true);
        $this->markBudgetEligible($restricted['file'],$user->id);
        $qa = ArchiveFixtures::game($user);
        $this->markBudgetEligible($qa['file'],$user->id);
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        foreach ([$next,$restricted,$qa] as $game) {
            DB::table('player_indexjson')->insert([
                'gamefile_id'=>$game['file'],'key'=>'synthetic-private-key-ä','value'=>'fixture','filename'=>'fixture.txt',
            ]);
        }
        $before = DB::table('player_indexjson')->orderBy('id')->get()->all();
        $first = $this->assess($file-1);
        $this->assertSame(1,$first['within_budget']);
        $this->assertSame($file,$first['next_after']);
        $this->assertTrue($first['has_more']);
        $second = $this->assess($first['next_after']);
        $this->assertSame($next['file'],$second['next_after']);
        $this->assertSame(strlen('synthetic-private-key-ä'),$second['max_key_bytes_observed']);
        $this->assertFalse($second['has_more']);
        $this->assertStringNotContainsString('synthetic-private-key', Artisan::output());
        $this->assertSame(0,$this->assess($second['next_after'],1,1)['checked']);
        $this->artisan('player:assess-index-budget',['--limit'=>'26'])->assertExitCode(1);
        $this->artisan('player:assess-index-budget',['--after'=>'-1'])->assertExitCode(1);
        $this->assertEquals($before, DB::table('player_indexjson')->orderBy('id')->get()->all());
    }

    public function test_both_player_routes_share_real_nonblocking_file_locks(): void
    {
        [$user,$file,$entry] = $this->fixture();
        $reader = app(PlayerReadCapacity::class);
        $this->actingAs($user);
        $base = '/player/'.$file.'/games/default/';
        $this->get($base.$entry)->assertOk()->assertContent('synthetic player member');
        // The legacy MV route uses the first row as the archive prefix.
        // Set the synthetic row to the root, without changing its ID/member.
        DB::table('player_indexjson')->where('id',$entry)->update(['value'=>'']);
        // Independent descriptors hold the actual kernel locks.
        $handles = [];
        try {
            for ($i=0; $i<PlayerReadCapacity::SLOTS; $i++) {
                $handle = fopen(Storage::disk('player_read_locks')->path('slot-'.$i.'.lock'),'c');
                $this->assertIsResource($handle);
                $handles[] = $handle;
                $this->assertTrue(flock($handle,LOCK_EX|LOCK_NB));
            }
            $this->getJson($base.$entry)->assertStatus(503)->assertHeader('Retry-After','2');
            $this->getJson('/playermv/'.$file.'/fixture.txt')->assertStatus(503)->assertHeader('Retry-After','2');
            $this->getJson($base.'index.json')->assertStatus(503)->assertHeader('Retry-After','2');
            // Authorization precedes expensive processing/capacity refusal.
            DB::table('games_files')->where('id',$file)->update(['forbidden'=>1]);
            $this->getJson($base.$entry)->assertForbidden();
            DB::table('games_files')->where('id',$file)->update(['forbidden'=>0]);
            fclose(array_pop($handles));
            $this->get($base.$entry)->assertOk()->assertContent('synthetic player member');
            // A failed operation must not hold the last slot.
            $this->assertSame('ok',$reader->run(fn () => 'ok'));
            try {
                $reader->run(fn () => throw new \RuntimeException('synthetic failure'));
                $this->fail('Expected failure.');
            } catch (\RuntimeException $e) {
                $this->assertSame('synthetic failure',$e->getMessage());
            }
            $this->assertSame('ok',$reader->run(fn () => 'ok'));
        } finally {
            foreach ($handles as $handle) {
                fclose($handle);
            }
        }
        $this->get($base.$entry)->assertOk()->assertContent('synthetic player member');
    }

    public function test_unsafe_lock_files_are_refused_without_touching_original(): void
    {
        [$user,$file,$entry] = $this->fixture();
        $disk = Storage::disk('player_read_locks');
        $original = Storage::disk('local')->path('games/fixture.zip');
        $bytes = file_get_contents($original);
        $slot = $disk->path('slot-0.lock');
        symlink($original,$slot);
        $this->actingAs($user)->getJson('/player/'.$file.'/games/default/'.$entry)->assertStatus(503);
        $this->assertTrue(is_link($slot));
        $this->assertSame($bytes,file_get_contents($original));
        unlink($slot);
        $this->assertTrue(link($original,$slot));
        $this->getJson('/player/'.$file.'/games/default/'.$entry)->assertStatus(503);
        $this->assertSame($bytes,file_get_contents($original));
        unlink($slot);
        $this->get('/player/'.$file.'/games/default/'.$entry)->assertOk()->assertContent('synthetic player member');
    }

    public function test_index_response_rejects_excess_rows_without_changing_existing_ids(): void
    {
        [$user,$file,$entry] = $this->fixture();
        $this->actingAs($user);
        $url = '/player/'.$file.'/games/default/index.json';
        $this->assertSame($entry,$this->get($url)->assertOk()->json()['picture/fixture']);
        $table = DB::table('player_indexjson');
        for ($offset=0; $offset<19999; $offset+=500) {
            $rows = [];
            for ($i=$offset; $i<min($offset+500,19999); $i++) {
                $rows[] = ['gamefile_id'=>$file,'key'=>'fixture-'.$i,'value'=>'fixture','filename'=>'fixture.txt'];
            }
            $table->insert($rows);
        }
        $response = $this->get($url)->assertOk();
        $this->assertSame($entry,$response->json()['picture/fixture']);
        $this->assertArrayHasKey('fixture-19998',$response->json());
        $this->markBudgetEligible($file,$user->id);
        $this->assertSame(20000,$this->assess($file-1)['max_rows_observed']);
        $table->insert(['gamefile_id'=>$file,'key'=>'overflow','value'=>'fixture','filename'=>'fixture.txt']);
        $this->getJson($url)->assertStatus(413);
        $overflow = $this->assess($file-1,1,1);
        $this->assertSame(20001,$overflow['max_rows_observed']);
        $this->assertSame(1,$overflow['row_limit_exceeded']);
        $this->assertDatabaseCount('player_indexjson',20001);
        $this->assertDatabaseHas('player_indexjson',['id'=>$entry,'key'=>'picture\\/fixture']);
    }

    public function test_index_response_rejects_excess_key_bytes(): void
    {
        [$user,$file,$entry] = $this->fixture();
        $this->actingAs($user);
        $table = DB::table('player_indexjson');
        $rows = array_fill(0,128,['gamefile_id'=>$file,'key'=>str_repeat('x',1024),'value'=>'fixture','filename'=>'fixture.txt']);
        for ($i=0;$i<64;$i++) {
            $table->insert($rows);
        }
        $this->getJson('/player/'.$file.'/games/default/index.json')->assertStatus(413);
        $this->markBudgetEligible($file,$user->id);
        $overflow = $this->assess($file-1,1,1);
        $this->assertSame(1,$overflow['key_byte_limit_exceeded']);
        $this->assertSame(0,$overflow['row_limit_exceeded']);
        $this->assertSame(8 * 1024 * 1024 + strlen('picture\\/fixture'),$overflow['max_key_bytes_observed']);
        $this->assertDatabaseCount('player_indexjson',8193);
        $this->assertDatabaseHas('player_indexjson',['id'=>$entry]);
    }
}
