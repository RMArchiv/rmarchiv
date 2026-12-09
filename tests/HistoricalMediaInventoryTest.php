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
        $disk=Storage::disk('local');
        $disk->put('attachments/shared.png','synthetic immutable bytes');
        $disk->put('attachments/unmatched.png','synthetic unrelated bytes');
        $this->assertTrue(link($disk->path('attachments/unmatched.png'),$disk->path('attachments/public.png')));
        $this->assertTrue(symlink($disk->path('attachments/shared.png'),$disk->path('attachments/private.png')));
        $disk->makeDirectory('attachments/historical.png');
        $disk->put('attachments/historical.png/child.png','synthetic nested bytes');
        $before=DB::table('games')->orderBy('id')->get()->all();
        $this->assertSame(0,Artisan::call('security:audit-historical-media'));
        $output=Artisan::output();
        $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);
        $this->assertTrue($result['scan_complete']);
        $this->assertSame(5,$result['unique_candidates']);
        $this->assertSame(['public_only'=>1,'restricted_only'=>2,'mixed'=>1,'historical_only'=>1],$result['classes']);
        $this->assertSame(1,$result['historical_overlap']);
        $this->assertArrayNotHasKey('files',$result);
        $this->assertSame(['no_non_revision_row'=>1,'single_non_revision_row'=>2,
            'multiple_non_revision_rows'=>2,'single_non_revision_context'=>3,
            'multiple_non_revision_contexts'=>1,'multiple_any_rows'=>2],$result['reference_counts']);
        $this->assertSame(1,$result['single_context_by_class']['mixed']['games']);
        $this->assertSame(1,$result['single_context_by_class']['restricted_only']['comments']);
        $this->assertSame(1,$result['reference_counts_by_class']['restricted_only']['multiple_non_revision_contexts']);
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

        $this->assertSame(0,Artisan::call('security:audit-historical-media',['--check-files'=>true]));
        $fileOutput=Artisan::output();
        $files=json_decode($fileOutput,true,512,JSON_THROW_ON_ERROR)['files'];
        $this->assertTrue($files['complete']);
        $this->assertSame(5,$files['directory_entries']);
        $this->assertSame(['regular'=>1,'hardlinked'=>1,'unreadable'=>0,'unsafe'=>2,'missing'=>1],$files['candidates']);
        $this->assertSame(1,$files['by_class']['mixed']['regular']);
        $this->assertSame(1,$files['by_class']['public_only']['hardlinked']);
        $this->assertSame(1,$files['by_class']['restricted_only']['missing']);
        $this->assertSame(1,$files['by_class']['restricted_only']['unsafe']);
        $this->assertSame(1,$files['by_class']['historical_only']['unsafe']);
        $this->assertSame(1,$files['by_class_and_reference_shape']['mixed']['multiple_rows_single_context']['regular']);
        $this->assertSame(1,$files['by_class_and_reference_shape']['restricted_only']['multiple_contexts']['unsafe']);
        $this->assertSame(1,$files['by_class_and_reference_shape']['restricted_only']['single_row']['missing']);
        $this->assertSame(1,$files['unmatched_entries']['hardlinked']);
        foreach (['shared.png','public.png','private.png','historical.png','comment.png','excluded.png','unmatched.png','child.png'] as $private) {
            $this->assertStringNotContainsString($private,$fileOutput);
        }
        $this->assertSame('synthetic immutable bytes',$disk->get('attachments/shared.png'));
        $this->assertSame('synthetic unrelated bytes',$disk->get('attachments/unmatched.png'));
        $this->assertSame('synthetic nested bytes',$disk->get('attachments/historical.png/child.png'));
        $this->assertTrue(is_link($disk->path('attachments/private.png')));
        $this->assertSame(2,lstat($disk->path('attachments/public.png'))['nlink']);
        $this->assertEquals($before,DB::table('games')->orderBy('id')->get()->all());

        // Re-evaluate current visibility; no persisted classifications.
        DB::table('user_lists')->where('id',$list)->update(['is_public'=>1]);
        DB::table('games')->where('id',$restricted['game'])->update(['nsfw'=>0]);
        $updated=app(HistoricalMediaInventory::class)->report();
        $this->assertSame(['public_only'=>3,'restricted_only'=>0,'mixed'=>1,'historical_only'=>1],$updated['classes']);
        $this->assertSame(1,Artisan::call('security:audit-historical-media',['--limit'=>'1']));
        $partial=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertFalse($partial['scan_complete']);
        $this->assertSame(1,$partial['rows']);
        $this->assertSame(1,Artisan::call('security:audit-historical-media',['--limit'=>'1','--check-files'=>true]));
        $partial=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(['complete'=>false,'reason'=>'reference-scan-incomplete'],$partial['files']);
        $this->artisan('security:audit-historical-media',['--limit'=>'0'])
            ->expectsOutput('Historical media inventory refused.')->assertFailed();
    }

    public function test_unavailable_or_linked_root_does_not_claim_missing_files(): void
    {
        $disk=Storage::disk('local');
        $owner=ArchiveFixtures::account('media-inventory-unavailable');
        $game=ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$game['game'])->update(['desc_md'=>'/storage/attachments/absent.png']);
        $this->assertSame(1,Artisan::call('security:audit-historical-media',['--check-files'=>true]));
        $report=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertTrue($report['scan_complete']);
        $this->assertSame(['complete'=>false,'reason'=>'storage-unavailable'],$report['files']);
        $disk->makeDirectory('different');
        $disk->put('different/absent.png','untouched');
        $this->assertTrue(symlink($disk->path('different'),$disk->path('attachments')));
        $this->assertSame(1,Artisan::call('security:audit-historical-media',['--check-files'=>true]));
        $report=json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame(['complete'=>false,'reason'=>'storage-unavailable'],$report['files']);
        $this->assertSame('untouched',$disk->get('different/absent.png'));
        unlink($disk->path('attachments'));
        $disk->makeDirectory('attachments');
        $result=app(HistoricalMediaInventory::class)->report(checkFiles:true);
        $this->assertTrue($result['files']['complete']);
        $this->assertSame(1,$result['files']['candidates']['missing']);
        $this->assertSame(0,$result['files']['directory_entries']);
    }
}
