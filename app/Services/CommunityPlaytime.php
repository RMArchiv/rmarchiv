<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\GameVisibility;
use Illuminate\Support\Facades\DB;

/** B3 candidate. Publication is separately gated and must remain off until privacy approval. */
final class CommunityPlaytime
{
    public const MIN_ACCOUNTS=20;

    /** The only public presentation contract: no raw count, user, time or filter. */
    public function forPublicGame(int $gameId): ?array
    {
        if (config('playtime.community_public_enabled')!==true) return null;
        return $this->candidate($gameId);
    }

    public function candidate(int $gameId): ?array
    {
        if (config('playtime.community_aggregation_enabled')!==true
            || config('playtime.community_consent_enabled')!==true
            || config('playtime.enabled')!==true || config('library.enabled')!==true) return null;

        $perAccount=GameVisibility::apply(DB::table('play_sessions as s')
            ->join('games','games.id','=','s.game_id')
            ->join('games_files as f','f.id','=','s.gamefile_id')
            ->join('users as u','u.id','=','s.user_id')
            ->join('playtime_community_consents as c','c.user_id','=','s.user_id'),false)
            ->where('s.game_id',$gameId)->whereColumn('f.game_id','s.game_id')
            ->whereNull('u.banned_at')->whereNull('f.deleted_at')->where('f.forbidden',0)
            ->where('c.enabled',true)->where('c.policy_version',CommunityPlaytimeConsent::POLICY_VERSION)
            ->whereIn('s.state',['ended','expired','superseded'])
            ->where('s.seconds','>',0)
            ->groupBy('s.user_id')->selectRaw('SUM(s.seconds) AS seconds');
        $row=DB::query()->fromSub($perAccount,'accounts')
            ->selectRaw('COUNT(*) AS accounts, AVG(seconds) AS average_seconds')
            ->havingRaw('COUNT(*) >= ?', [self::MIN_ACCOUNTS])->first();
        if (!$row) return null;
        // Coarse 15-minute rounding; do not emit exact counts or raw totals.
        return ['average_minutes'=>(int)(round((float)$row->average_seconds/900)*15)];
    }
}
