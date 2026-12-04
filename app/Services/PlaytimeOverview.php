<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\GameVisibility;
use Illuminate\Support\Facades\DB;

final class PlaytimeOverview
{
    public function forUser(User $actor,array $filters): array
    {
        abort_unless(config('library.enabled')===true && config('playtime.enabled')===true,404);
        $actor=app(PlaytimePrivacy::class)->authorize($actor);

        // Union before aggregation: multiple sessions never multiply manual values.
        $manual=DB::table('user_manual_playtimes')->where('user_id',$actor->id)
            ->selectRaw('game_id, seconds AS manual_seconds, 0 AS automatic_seconds');
        $automatic=DB::table('play_sessions')->where('user_id',$actor->id)
            ->selectRaw('game_id, 0 AS manual_seconds, seconds AS automatic_seconds');
        $grouped=DB::query()->fromSub($manual->unionAll($automatic),'times')->groupBy('game_id')
            ->selectRaw('game_id, SUM(manual_seconds) AS manual_seconds, SUM(automatic_seconds) AS automatic_seconds')
            ->havingRaw('SUM(manual_seconds) > 0 OR SUM(automatic_seconds) > 0');
        $visible=GameVisibility::apply(DB::query()->fromSub($grouped,'totals')
            ->join('games','games.id','=','totals.game_id'),GameVisibility::allowsNsfw($actor));
        $summary=(clone $visible)->selectRaw('COUNT(*) AS games, COALESCE(SUM(totals.manual_seconds),0) AS manual_seconds, COALESCE(SUM(totals.automatic_seconds),0) AS automatic_seconds')->first();
        $rows=(clone $visible)->select(['games.id','games.title','games.subtitle','totals.manual_seconds','totals.automatic_seconds']);
        $term=trim($filters['q'] ?? '');
        if ($term!=='') {
            $term=strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']);
            $rows->where(fn($q)=>$q->whereRaw("games.title LIKE ? ESCAPE '!'",['%'.$term.'%'])
                ->orWhereRaw("games.subtitle LIKE ? ESCAPE '!'",['%'.$term.'%']));
        }
        match($filters['sort'] ?? 'automatic') {
            'manual'=>$rows->orderByDesc('totals.manual_seconds'),
            'title'=>$rows->orderBy('games.title'),
            default=>$rows->orderByDesc('totals.automatic_seconds'),
        };
        $entries=$rows->orderBy('games.id')->paginate(24)->appends(array_filter([
            'q'=>$filters['q'] ?? '', 'sort'=>$filters['sort'] ?? 'automatic',
        ],fn($v)=>$v!==''));
        return ['summary'=>$summary,'entries'=>$entries,'filters'=>$filters];
    }
}
