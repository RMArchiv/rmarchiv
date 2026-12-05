<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class PlaySessionExpiry
{
    private function candidates(int $now)
    {
        return DB::table('play_sessions')->whereIn('state',['active','paused'])
            ->where(function ($query) use ($now) {
                $query->where('started_at_epoch','<=',$now-PlaySessions::MAX_SESSION_SECONDS)
                    ->orWhere(function ($query) use ($now) {
                        $query->where('state','active')
                            ->where('last_seen_epoch','<',$now-PlaySessions::LEASE_SECONDS);
                    });
            });
    }

    /** Recheck expiry in the update itself: a concurrent renewal may win. No credit or deletion. */
    public function expire(int $limit=500): int
    {
        if ($limit<1 || $limit>5000) throw new \InvalidArgumentException('Invalid expiry batch size.');
        $now=now('UTC')->timestamp;
        $ids=$this->candidates($now)->orderBy('id')->limit($limit)->pluck('id');
        if ($ids->isEmpty()) return 0;
        return $this->candidates($now)->whereIn('id',$ids)->update(['state'=>'expired','updated_at'=>now()]);
    }
}
