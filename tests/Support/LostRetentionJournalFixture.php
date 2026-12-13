<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Services\DatabaseErasureJournal;
use Illuminate\Support\Facades\DB;

/** Extra synthetic pre-terminal SQL backup fixture; only invoked by fenced CI. */
final class LostRetentionJournalFixture
{
    private const STAMP='2024-01-01 12:00:00';
    public const SCOPES=['lost_hint','lost_action','lost_proposer','lost_reviewer','lost_hint'];

    public static function seed(array $ids): array
    {
        $game=ArchiveFixtures::game(User::findOrFail($ids['catalog']))['game'];
        $event=fn($revision,$state)=>DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$game,'revision'=>$revision,'state'=>$state,'actor_id'=>$ids['preserved'],'created_at'=>self::STAMP,
        ]);
        $pending=$event(1,'pending');
        $search=$event(2,'searching');
        $hint=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$search,'submitted_by'=>$ids['preserved'],'hint'=>'Synthetic retention body','created_at'=>self::STAMP,
        ]);
        $source=DB::table('archive_sources')->insertGetId([
            'game_id'=>$game,'kind'=>'other','source_label'=>'Synthetic retention source','created_at'=>self::STAMP,'updated_at'=>self::STAMP,
        ]);
        $review=DB::table('lost_game_recovery_reviews')->insertGetId([
            'search_event_id'=>$search,'hint_id'=>$hint,'source_id'=>$source,'source_revision'=>1,
            'proposed_by'=>$ids['preserved'],'reviewed_by'=>$ids['catalog'],'state'=>'rejected',
            'created_at'=>self::STAMP,'reviewed_at'=>self::STAMP,
        ]);
        $targets=[
            ['lost_game_recovery_hints',$hint,['submitted_by'=>null,'hint'=>'']],
            ['lost_game_search_events',$pending,['actor_id'=>null]],
            ['lost_game_search_events',$search,[]],
            ['lost_game_recovery_reviews',$review,['proposed_by'=>null,'reviewed_by'=>null]],
            ['archive_sources',$source,[]],
        ];
        $expected=[];
        foreach ($targets as [$table,$id,$change]) {
            $expected[]=['table'=>$table,'id'=>(int)$id,'digest'=>hash('sha256',serialize(
                array_replace((array)DB::table($table)->find($id),$change)))];
        }
        return ['game'=>(int)$game,'pending'=>(int)$pending,'search'=>(int)$search,'hint'=>(int)$hint,
            'review'=>(int)$review,'expected'=>$expected];
    }

    public static function erase(array $f,array $ids): void
    {
        // This hint and terminal event are deliberately NOT in the older dump.
        $extra=DB::table('lost_game_recovery_hints')->insertGetId([
            'search_event_id'=>$f['search'],'submitted_by'=>$ids['catalog'],'hint'=>'Synthetic post-backup hint','created_at'=>self::STAMP,
        ]);
        DB::table('lost_game_search_events')->insert([
            'game_id'=>$f['game'],'revision'=>3,'state'=>'withdrawn','actor_id'=>$ids['preserved'],'created_at'=>self::STAMP,
        ]);
        $journal=app(DatabaseErasureJournal::class);
        $date=now(config('app.timezone'))->format('Y-m-d');
        foreach (array_map(null,self::SCOPES,[$f['hint'],$f['pending'],$f['review'],$f['review'],$extra]) as [$scope,$id]) {
            DatabaseJournalFixture::check($journal->redactRetention($scope,(int)$id,$date));
            DatabaseJournalFixture::check(!$journal->redactRetention($scope,(int)$id,$date));
        }
    }

    public static function verify(array $f,bool $source): void
    {
        foreach ($f['expected'] as $entry) {
            $row=DB::table($entry['table'])->find($entry['id']);
            DatabaseJournalFixture::check($row!==null && hash_equals($entry['digest'],hash('sha256',serialize((array)$row))));
        }
        $events=DB::table('lost_game_search_events')->where('game_id',$f['game']);
        $hints=DB::table('lost_game_recovery_hints')->where('search_event_id',$f['search']);
        DatabaseJournalFixture::check($events->count()===($source?3:2) && $hints->count()===($source?2:1));
        DatabaseJournalFixture::check(!$hints->where(fn($q)=>$q->whereNotNull('submitted_by')->orWhere('hint','<>',''))->exists());
        DatabaseJournalFixture::check(DB::table('lost_game_recovery_reviews')->where('search_event_id',$f['search'])->count()===1);
    }
}
