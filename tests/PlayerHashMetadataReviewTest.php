<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PlayerHashMetadataReview;
use App\Services\PlayerIndexBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class PlayerHashMetadataReviewTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $name): array
    {
        $owner = ArchiveFixtures::account($name);
        $game = ArchiveFixtures::game($owner);
        DB::table('makers')->insertOrIgnore([
            'id'=>2,'title'=>'Synthetic engine','short'=>'fixture','website_url'=>'',
            'user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('games')->where('id',$game['game'])->update(['maker_id'=>2]);
        return $game;
    }

    private function index(int $id, string $key): void
    {
        DB::table('player_indexjson')->insert([
            'gamefile_id'=>$id,'key'=>$key,'value'=>$key,'filename'=>'synthetic.zip-member',
        ]);
    }

    private function relation(int $id, string $key, int $hash): void
    {
        DB::table('player_file_gamefile_rel')->insert([
            'gamefile_id'=>$id,'orig_filename'=>$key,'file_hash_id'=>$hash,
        ]);
    }

    private function hashRecord(string $hash): int
    {
        return DB::table('player_file_hashes')->insertGetId([
            'filehash'=>$hash,'supported'=>0,'description'=>'Synthetic metadata',
        ]);
    }

    public function test_exact_key_coverage_does_not_conflate_aliases_or_conflicting_ids(): void
    {
        $game = $this->fixture('metadata-fixture');
        $id = $game['file'];
        $first = $this->hashRecord(sha1('synthetic first'));
        $second = $this->hashRecord(sha1('synthetic second'));
        $invalid = $this->hashRecord('not-a-sha1');
        foreach (['picture\\/fixture','picture\\/fixture','picture\\/other','sound\\/missing','./rpg_rt.ldb'] as $key) {
            $this->index($id,$key);
        }
        foreach ([$first,$first,$second] as $hash) $this->relation($id,'picture\\/fixture',$hash);
        $this->relation($id,'PICTURE/OTHER',$invalid);
        $this->relation($id,'unmatched',2147483647);
        $this->relation($id,'./rpg_rt.ldb',$first);
        $before = DB::table('player_file_gamefile_rel')->orderBy('id')->get();
        $indices = DB::table('player_indexjson')->orderBy('id')->get();
        $hashes = DB::table('player_file_hashes')->orderBy('id')->get();
        $this->assertSame(1,Artisan::call('player:assess-hash-metadata',['--limit'=>'1']));
        $receipt = json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $m = $receipt['metadata'];
        $this->assertSame(1,$m['complete']);
        $this->assertSame(5,$m['index_rows']);
        $this->assertSame(4,$m['distinct_index_keys']);
        $this->assertSame(1,$m['duplicate_index_keys']);
        $this->assertSame(6,$m['relation_rows']);
        $this->assertSame(4,$m['distinct_relation_keys']);
        $this->assertSame(2,$m['duplicate_relation_keys']);
        $this->assertSame(1,$m['conflicting_relation_keys']);
        $this->assertSame(4,$m['exact_index_key_rows']);
        $this->assertSame(1,$m['normalized_only_rows']);
        $this->assertSame(1,$m['other_key_rows']);
        $this->assertSame(2,$m['index_keys_without_exact_relation']);
        $this->assertSame(1,$m['dangling_hash_rows']);
        $this->assertSame(1,$m['invalid_hash_rows']);
        $this->assertSame(0,$m['versions_with_exact_key_coverage']);
        $this->assertStringNotContainsString('unmatched',Artisan::output());
        $this->assertStringNotContainsString(sha1('synthetic first'),Artisan::output());
        $this->assertEquals($before,DB::table('player_file_gamefile_rel')->orderBy('id')->get());
        $this->assertEquals($indices,DB::table('player_indexjson')->orderBy('id')->get());
        $this->assertEquals($hashes,DB::table('player_file_hashes')->orderBy('id')->get());
    }

    public function test_metadata_cursor_count_exclusions_and_budget_refusal(): void
    {
        $hash = $this->hashRecord(sha1('metadata fixture'));
        $valid = $this->fixture('metadata-valid');
        $second = $this->fixture('metadata-second');
        $qa = $this->fixture('metadata-qa');
        $noRelations = $this->fixture('metadata-no-relations');
        DB::table('games')->where('id',$qa['game'])->update(['internal_qa'=>1]);
        foreach ([$valid,$second,$qa] as $game) {
            $this->relation($game['file'],'fixture',$hash);
            $this->index($game['file'],'fixture');
        }
        $this->assertSame(0,Artisan::call('player:assess-hash-metadata',['--count'=>true]));
        $this->assertSame(['total'=>2,'remaining'=>2],json_decode(Artisan::output(),true));
        $this->assertSame(0,Artisan::call('player:assess-hash-metadata',['--limit'=>'1']));
        $first = json_decode(Artisan::output(),true);
        $this->assertSame(1,$first['metadata']['versions_with_exact_key_coverage']);
        $this->assertTrue($first['has_more']);
        $this->assertSame(0,Artisan::call('player:assess-hash-metadata',['--after'=>(string)$first['next_after'],'--limit'=>'1']));
        $last = json_decode(Artisan::output(),true);
        $this->assertFalse($last['has_more']);
        $this->assertSame($second['file'],$last['next_after']);
        $this->artisan('player:assess-hash-metadata',['--limit'=>'101'])->assertExitCode(1);
        $rows = array_fill(0,PlayerIndexBudget::MAX_ROWS,[
            'gamefile_id'=>$second['file'],'key'=>'fixture','value'=>'fixture','filename'=>'fixture',
        ]);
        foreach (array_chunk($rows,500) as $chunk) DB::table('player_indexjson')->insert($chunk);
        $result = app(PlayerHashMetadataReview::class)->inspect($second['file']);
        $this->assertSame(1,$result['budget_rejected']);
        $this->assertSame(0,$result['complete']);
        $this->assertSame(0,$result['versions_with_exact_key_coverage']);
        $this->assertSame(PlayerIndexBudget::MAX_ROWS+1,DB::table('player_indexjson')->where('gamefile_id',$second['file'])->count());
    }
}
