<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ManualPlaytime
{
    // Ten years of manually reported cumulative time, in integer seconds.
    public const MAX_SECONDS = 315360000;

    private function actor(User $actor, bool $lock = false): User
    {
        abort_unless(config('library.enabled') === true && config('playtime.enabled') === true,404);
        $fresh = User::query()->when($lock,fn ($query)=>$query->lockForUpdate())->findOrFail($actor->id);
        abort_if($fresh->isBanned(),403);
        return $fresh;
    }

    private function owned(User $actor)
    {
        return DB::table('user_manual_playtimes')->where('user_id',$actor->id);
    }

    private function snapshot(?object $row): array
    {
        return ['seconds'=>(int)($row->seconds ?? 0),'revision'=>(int)($row->revision ?? 0)];
    }

    public function get(User $actor,int $gameId): array
    {
        $actor=$this->actor($actor);
        Game::visibleTo($actor)->findOrFail($gameId);
        return $this->snapshot($this->owned($actor)->where('game_id',$gameId)->first());
    }

    /** Replace the manual total, never add a client-reported delta to it. */
    public function replace(User $actor,int $gameId,array $input,int $generation=0): array
    {
        $actor=$this->actor($actor);
        abort_if(array_diff(array_keys($input),['seconds','revision']),422);
        $data=Validator::make($input,[
            'seconds'=>['required','integer','min:0','max:'.self::MAX_SECONDS],
            'revision'=>['required','integer','min:0','max:'.PHP_INT_MAX],
        ])->validate();
        $seconds=(int)$data['seconds'];
        $expected=(int)$data['revision'];
        return DB::transaction(function () use ($actor,$gameId,$seconds,$expected,$generation) {
            $actor=$this->actor($actor,true);
            app(PlaytimeGeneration::class)->requireCurrent($actor,$generation);
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $query=$this->owned($actor)->where('game_id',$gameId);
            $row=$query->lockForUpdate()->first();
            $current=$this->snapshot($row);
            // An exact retry is harmless, including a retry after the first commit.
            if ($current['seconds']===$seconds && ($expected===$current['revision']
                || ($row && $expected===$current['revision']-1))) return $current;
            abort_unless($expected===$current['revision'],409);
            $next=$expected+1;
            abort_unless(is_int($next),409);
            $now=now();
            if ($row) {
                $query->update(['seconds'=>$seconds,'revision'=>$next,'updated_at'=>$now]);
            } else {
                DB::table('user_manual_playtimes')->insert([
                    'user_id'=>$actor->id,'game_id'=>$gameId,'seconds'=>$seconds,
                    'revision'=>$next,'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
            return $this->snapshot($query->first());
        },3);
    }

    /** Owner-only privacy export, including records for subsequently hidden games. */
    public function export(User $actor): iterable
    {
        $actor=$this->actor($actor);
        foreach ($this->owned($actor)->orderBy('id')->cursor() as $row) {
            yield ['game_id'=>(int)$row->game_id]+$this->snapshot($row);
        }
    }

    /** Zero is an explicit correction; retain the revision against stale requests. */
    public function clear(User $actor,int $gameId,int $revision,int $generation=0): array
    {
        return $this->replace($actor,$gameId,['seconds'=>0,'revision'=>$revision],$generation);
    }
}
