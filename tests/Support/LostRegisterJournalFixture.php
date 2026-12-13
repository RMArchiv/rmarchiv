<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\LostGamePrivacy;
use Illuminate\Support\Facades\DB;

/** Synthetic register data inside the already fenced journal fixture. */
final class LostRegisterJournalFixture
{
    private const TABLES=['lost_game_search_events','lost_game_recovery_hints','lost_game_recovery_reviews'];

    private static function rows(string $table,int $game): array
    {
        $query=DB::table($table);
        if ($table==='lost_game_search_events') $query->where('game_id',$game);
        else $query->whereIn('search_event_id',DB::table('lost_game_search_events')->where('game_id',$game)->select('id'));
        return $query->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
    }

    public static function seed(array $ids,int $game): array
    {
        if (!app(LostGamePrivacy::class)->available(DB::connection())) return [];
        foreach (self::TABLES as $table) DatabaseJournalFixture::check(!DB::table($table)->exists());
        $stamp=now()->toDateTimeString();
        $source=DB::table('archive_sources')->insertGetId([
            'game_id'=>$game,'kind'=>'other','source_label'=>'Synthetic register restore source',
            'created_at'=>$stamp,'updated_at'=>$stamp,
        ]);
        DB::table('lost_game_search_events')->insert([
            'game_id'=>$game,'revision'=>1,'state'=>'pending','actor_id'=>$ids['deleted'],'created_at'=>$stamp,
        ]);
        $event=DB::table('lost_game_search_events')->insertGetId([
            'game_id'=>$game,'revision'=>2,'state'=>'searching','actor_id'=>$ids['preserved'],'created_at'=>$stamp,
        ]);
        foreach (['erased','deleted','preserved'] as $role) {
            $hint=DB::table('lost_game_recovery_hints')->insertGetId([
                'search_event_id'=>$event,'submitted_by'=>$ids[$role],'hint'=>'Synthetic private hint '.$role,'created_at'=>$stamp,
            ]);
            DB::table('lost_game_recovery_reviews')->insert([
                'search_event_id'=>$event,'hint_id'=>$hint,'source_id'=>$source,'source_revision'=>1,
                'proposed_by'=>$ids[$role],'reviewed_by'=>$ids[$role]===$ids['preserved']?$ids['deleted']:$ids['preserved'],
                'state'=>'rejected','created_at'=>$stamp,'reviewed_at'=>$stamp,
            ]);
        }
        $expected=['game'=>$game];
        foreach (self::TABLES as $table) {
            $rows=self::rows($table,$game);
            foreach ($rows as &$row) {
                if ($table==='lost_game_recovery_hints' && in_array((int)$row['submitted_by'],[$ids['erased'],$ids['deleted']],true)) {
                    $row['submitted_by']=null;
                    $row['hint']='';
                }
                foreach (['actor_id','proposed_by','reviewed_by'] as $column) {
                    if (isset($row[$column]) && (int)$row[$column]===$ids['deleted']) $row[$column]=null;
                }
            }
            unset($row);
            $expected[$table]=hash('sha256',serialize($rows));
        }
        $expected['source']=hash('sha256',serialize((array)DB::table('archive_sources')->find($source)));
        $expected['source_id']=(int)$source;
        return $expected;
    }

    public static function verify(array $expected,array $ids,bool $withRetention=false): void
    {
        $privacy=app(LostGamePrivacy::class);
        if ($expected===[]) {
            DatabaseJournalFixture::check(!$privacy->available(DB::connection()));
            return;
        }
        DatabaseJournalFixture::check($privacy->available(DB::connection()));
        foreach (self::TABLES as $table) {
            $rows=self::rows($table,(int)$expected['game']);
            if (!$withRetention) DatabaseJournalFixture::check(DB::table($table)->count()===count($rows));
            DatabaseJournalFixture::check(hash_equals($expected[$table],hash('sha256',serialize($rows))));
        }
        DatabaseJournalFixture::check(hash_equals($expected['source'],hash('sha256',
            serialize((array)DB::table('archive_sources')->find($expected['source_id'])))));
        $privacy->requireNoRawActor(DB::connection(),$ids['deleted']);
        DatabaseJournalFixture::check(!DB::table('lost_game_recovery_hints')->where('submitted_by',$ids['erased'])->exists());
        // A scoped erasure leaves moderation attribution intact.
        DatabaseJournalFixture::check(DB::table('lost_game_recovery_reviews')->where('proposed_by',$ids['erased'])->exists());
    }
}
