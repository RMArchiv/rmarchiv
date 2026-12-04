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
        return DB::transaction(function () use ($actor,$generation) {
            $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($fresh->isBanned(),403);
            $next=app(PlaytimeGeneration::class)->advance($fresh,$generation);
            app(CommunityPlaytimeConsent::class)->revokeForErasure($fresh);
            DB::table('play_sessions')->where('user_id',$fresh->id)->delete();
            DB::table('user_manual_playtimes')->where('user_id',$fresh->id)->delete();
            return $next;
        },3);
    }

    /** Bounded keyset reads; only the authenticated account's own records. */
    public function records(User $actor): iterable
    {
        $actor=$this->authorize($actor);
        $consent=app(CommunityPlaytimeConsent::class)->export($actor);
        if ($consent!==null) yield $consent;
        foreach (DB::table('user_manual_playtimes')->where('user_id',$actor->id)->lazyById(200) as $row) {
            yield ['kind'=>'manual','game_id'=>(int)$row->game_id,'seconds'=>(int)$row->seconds,
                'revision'=>(int)$row->revision,'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
        }
        foreach (DB::table('play_sessions')->where('user_id',$actor->id)->lazyById(200) as $row) {
            // Omit operational request identifiers and never resolve hidden titles.
            yield ['kind'=>'automatic','game_id'=>(int)$row->game_id,'gamefile_id'=>(int)$row->gamefile_id,
                'seconds'=>(int)$row->seconds,'state'=>$row->state,
                'started_at_epoch'=>(int)$row->started_at_epoch,'last_seen_epoch'=>(int)$row->last_seen_epoch];
        }
    }
}
