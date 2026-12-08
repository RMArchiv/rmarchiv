<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PlaytimePrivacy
{
    /** Access remains available when collection is switched off. No catalog joins. */
    public function authorize(User $actor): User
    {
        $fresh=User::findOrFail($actor->id);
        abort_if($fresh->isBanned(),403);
        return $fresh;
    }

    public function erase(User $actor,int $generation): int
    {
        app(DatabaseErasureJournal::class)->requireTransactionalScope('playtime');
        return DB::transaction(function () use ($actor,$generation) {
            $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($fresh->isBanned(),403);
            $next=app(PlaytimeGeneration::class)->advance($fresh,$generation);
            app(CommunityPlaytimeConsent::class)->revokeForErasure($fresh);
            DB::table('play_sessions')->where('user_id',$fresh->id)->delete();
            DB::table('user_manual_playtimes')->where('user_id',$fresh->id)->delete();
            app(DatabaseErasureJournal::class)->append($fresh,'playtime',$next);
            return $next;
        },3);
    }

    /** Bounded keyset reads; only the authenticated account's own records. */
    public function records(User $actor,IsolatedSuspendedPrivacyGrant|RestrictedPrivacyExport|null $grant=null): iterable
    {
        $actor=$grant?$grant->actor($actor,'export'):$this->authorize($actor);
        $consent=app(CommunityPlaytimeConsent::class)->export($actor);
        if ($consent!==null) yield $consent;
        foreach (DB::table('user_manual_playtimes')->where('user_id',$actor->id)->lazyById(200) as $row) {
            yield ['kind'=>'manual','game_id'=>(int)$row->game_id,'seconds'=>(int)$row->seconds,
                'revision'=>(int)$row->revision,'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
        }
        foreach (DB::table('play_sessions')->where('user_id',$actor->id)->lazyById(200)->chunk(200) as $batch) {
            // Both streams are keyset-paged, without a query for every session or
            // materializing all retained intervals. Only one session's intervals are buffered.
            $rows=$batch->all();
            $credits=$this->creditRows(array_column($rows,'id'));
            foreach ($rows as $row) {
                $record=['kind'=>'automatic','game_id'=>(int)$row->game_id,'gamefile_id'=>(int)$row->gamefile_id,
                    'seconds'=>(int)$row->seconds,'state'=>$row->state,
                    'started_at_epoch'=>(int)$row->started_at_epoch,'last_seen_epoch'=>(int)$row->last_seen_epoch];
                $intervals=[];
                while ($credits->valid() && (int)$credits->current()->session_id===(int)$row->id) {
                    $credit=$credits->current();
                    // Exclude credits newer than this session snapshot; no replay identifiers.
                    if ((int)$credit->sequence<=(int)$row->last_sequence) $intervals[]=[
                        'start_epoch'=>(int)$credit->start_epoch,'end_epoch'=>(int)$credit->end_epoch,
                    ];
                    $credits->next();
                }
                if ($intervals!==[]) $record['confirmed_intervals']=$intervals;
                yield $record;
            }
        }
    }

    /** Composite keyset over a bounded batch of already-authorized session IDs. */
    private function creditRows(array $ids): \Generator
    {
        $session=0;$sequence=0;
        do {
            $page=DB::table('play_session_credits')->whereIn('session_id',$ids)
                ->where(fn($q)=>$q->where('session_id','>',$session)
                    ->orWhere(fn($same)=>$same->where('session_id',$session)->where('sequence','>',$sequence)))
                ->orderBy('session_id')->orderBy('sequence')->limit(200)->get();
            foreach ($page as $credit) {
                $session=(int)$credit->session_id;
                $sequence=(int)$credit->sequence;
                yield $credit;
            }
        } while ($page->count()===200);
    }
}
