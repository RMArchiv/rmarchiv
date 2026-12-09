<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Game;
use App\Services\HistoricalMediaInventory;
use Cmgmyr\Messenger\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

final class HistoricalMediaInventoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_parser_deduplicates_and_flags_unsupported_shapes(): void
    {
        $text='![a](/storage/attachments/first.png) '
            .'<img src="https://example.invalid/storage/attachments/first.png?size=1"> '
            .'&#47;storage%2Fattachments%2Fsecond.jpg '
            .'/storage/attachments/folder/third.png /storage/attachments/no.svg';
        $this->assertSame(['names'=>['first.png','second.jpg'],'unparsed'=>2],HistoricalMediaInventory::candidates($text));
        $this->assertSame(['names'=>[],'unparsed'=>1],HistoricalMediaInventory::candidates('/storage/attachments/picture.png.exe'));
    }

    public function test_inventory_classifies_current_and_historical_candidates_without_exposing_or_changing_data(): void
    {
        $owner=ArchiveFixtures::account('media-inventory-fixture');
        $public=ArchiveFixtures::game($owner);
        $restricted=ArchiveFixtures::game($owner,true);
        $prefix='/storage/attachments/';
        $shared=$prefix.'shared.png';
        $onlyPublic=$prefix.'public.png';
        $onlyPrivate=$prefix.'private.png';
        $old=$prefix.'historical.png';
        DB::table('games')->where('id',$public['game'])->update([
            'desc_md'=>$shared.' '.$onlyPublic,'desc_html'=>'<img src="'.$shared.'">',
        ]);
        DB::table('games')->where('id',$restricted['game'])->update([
            'desc_md'=>$shared,'desc_html'=>'',
        ]);
        $list=DB::table('user_lists')->insertGetId([
            'user_id'=>$owner->id,'title'=>'Synthetic private collection','is_public'=>0,
            'desc_md'=>$onlyPrivate,'desc_html'=>'<img src="'.$onlyPrivate.'">',
        ]);
        $comment=DB::table('comments')->insertGetId([
            'user_id'=>$owner->id,'content_id'=>$restricted['game'],'content_type'=>'game',
            'comment_md'=>$prefix.'comment.png','comment_html'=>'','deleted'=>0,
        ]);
        $report=ArchiveFixtures::report($owner,$public['game']);
        DB::table('user_reports')->where('id',$report)->update(['reason'=>$onlyPrivate]);
        $thread=\Cmgmyr\Messenger\Models\Thread::create(['subject'=>'Synthetic inventory thread']);
        DB::table((new Message())->getTable())->insert([
            'thread_id'=>$thread->id,'user_id'=>$owner->id,'body'=>$onlyPrivate,
        ]);
        DB::table('revisions')->insert([
            'revisionable_type'=>Game::class,'revisionable_id'=>$public['game'],
            'user_id'=>$owner->id,'key'=>'desc_md','old_value'=>$old,'new_value'=>$shared,
        ]);
        // Revision inventory must exclude account fields and arbitrary keys.
        DB::table('revisions')->insert([
            'revisionable_type'=>\App\Models\User::class,'revisionable_id'=>$owner->id,
            'user_id'=>$owner->id,'key'=>'name','old_value'=>$prefix.'excluded.png',
        ]);
        Storage::disk('local')->put('attachments/shared.png','synthetic immutable bytes');
        $before=DB::table('games')->orderBy('id')->get()->all();
        $this->assertSame(0,Artisan::call('security:audit-historical-media'));
        $output=Artisan::output();
        $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);
        $this->assertTrue($result['scan_complete']);
        $this->assertSame(5,$result['unique_candidates']);
        $this->assertSame(['public_only'=>1,'restricted_only'=>2,'mixed'=>1,'historical_only'=>1],$result['classes']);
        $this->assertSame(1,$result['historical_overlap']);
        $this->assertSame(2,$result['contexts']['games']['public_refs']);
        $this->assertSame(1,$result['contexts']['games']['restricted_refs']);
        $this->assertSame(1,$result['contexts']['messages']['restricted_refs']);
        $this->assertSame(1,$result['contexts']['reports']['restricted_refs']);
        $this->assertSame(1,$result['contexts']['lists']['restricted_refs']);
        $this->assertSame(1,$result['contexts']['comments']['restricted_refs']);
        $this->assertSame(2,$result['contexts']['revisions']['historical_refs']);
        foreach (['shared.png','public.png','private.png','historical.png','comment.png','excluded.png','Synthetic private collection'] as $private) {
            $this->assertStringNotContainsString($private,$output);
        }
        $this->assertEquals($before,DB::table('games')->orderBy('id')->get()->all());
        $this->assertDatabaseHas('user_lists',['id'=>$list,'is_public'=>0,'desc_md'=>$onlyPrivate]);
        $this->assertDatabaseHas('comments',['id'=>$comment,'comment_md'=>$prefix.'comment.png']);
        $this->assertSame('synthetic immutable bytes',Storage::disk('local')->get('attachments/shared.png'));

        // Re-evaluate current visibility; no persisted classifications.
        DB::table('user_lists')->where('id',$list)->update(['is_public'=>1]);
        DB::table('games')->where('id',$restricted['game'])->update(['nsfw'=>0]);
        $updated=app(HistoricalMediaInventory::class)->report();
        $this->assertSame(['public_only'=>3,'restricted_only'=>0,'mixed'=>1,'historical_only'=>1],$updated['classes']);
        $this->assertSame(1,Artisan::call('security:audit-historical-media',['--limit'=>'1']));
        $partial=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertFalse($partial['scan_complete']);
        $this->assertSame(1,$partial['rows']);
        $this->artisan('security:audit-historical-media',['--limit'=>'0'])
            ->expectsOutput('Historical media inventory refused.')->assertFailed();
    }
}
