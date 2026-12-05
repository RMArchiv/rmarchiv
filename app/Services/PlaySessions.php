<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class PlaySessions
{
    public const LEASE_SECONDS = 45;
    public const MAX_SESSION_SECONDS = 43200;
    private const OPEN = ['active','paused'];

    private function actor(User $actor, bool $lock = false): User
    {
        abort_unless(config('library.enabled') === true && config('playtime.enabled') === true,404);
        $fresh = User::query()->when($lock,fn($q)=>$q->lockForUpdate())->findOrFail($actor->id);
        abort_if($fresh->isBanned(),403);
        return $fresh;
    }

    private function owned(User $actor)
    {
        return DB::table('play_sessions')->where('user_id',$actor->id);
    }

    private function file(User $actor,int $gameId,int $fileId): void
    {
        Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
        $file = GamesFile::where('game_id',$gameId)->lockForUpdate()->findOrFail($fileId);
        abort_unless(Gate::forUser($actor)->allows('play',$file),403);
    }

    private function key(string $key): string
    {
        abort_unless(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/',$key)===1,422);
        return $key;
    }

    private function snapshot(object $row): array
    {
        return ['session_key'=>$row->session_key,'state'=>$row->state,'seconds'=>(int)$row->seconds,'sequence'=>(int)$row->last_sequence];
    }

    /** Explicit new session claims the single per-user slot. Never credit the displaced tab. */
    public function start(User $actor,int $gameId,int $fileId,string $key,int $generation=0): array
    {
        $key=$this->key($key);
        return DB::transaction(function () use ($actor,$gameId,$fileId,$key,$generation) {
            $actor=$this->actor($actor,true);
            app(PlaytimeGeneration::class)->requireCurrent($actor,$generation);
            $this->file($actor,$gameId,$fileId);
            $query=$this->owned($actor)->where('session_key',$key);
            $row=$query->lockForUpdate()->first();
            if ($row) {
                abort_unless((int)$row->game_id===$gameId && (int)$row->gamefile_id===$fileId,409);
                return $this->snapshot($row);
            }
            $now=now('UTC')->timestamp;
            $this->owned($actor)->whereIn('state',self::OPEN)->update(['state'=>'superseded','updated_at'=>now()]);
            DB::table('play_sessions')->insert([
                'user_id'=>$actor->id,'game_id'=>$gameId,'gamefile_id'=>$fileId,'session_key'=>$key,
                'state'=>'active','seconds'=>0,'last_sequence'=>0,'last_event'=>'start',
                'started_at_epoch'=>$now,'last_seen_epoch'=>$now,'created_at'=>now(),'updated_at'=>now(),
            ]);
            return $this->snapshot($query->first());
        },3);
    }

    /** Client supplies intent and monotonic sequence only, never timestamps or duration. */
    public function event(User $actor,string $key,int $sequence,string $event,int $generation=0,?int $expectedFileId=null): array
    {
        $key=$this->key($key);
        abort_unless($sequence>=1 && $sequence<=4294967295 && in_array($event,['heartbeat','pause','resume','end'],true),422);
        return DB::transaction(function () use ($actor,$key,$sequence,$event,$generation,$expectedFileId) {
            $actor=$this->actor($actor,true);
            app(PlaytimeGeneration::class)->requireCurrent($actor,$generation);
            $query=$this->owned($actor)->where('session_key',$key);
            $row=$query->lockForUpdate()->first();
            abort_unless($row && ($expectedFileId===null || (int)$row->gamefile_id===$expectedFileId),404);
            $this->file($actor,(int)$row->game_id,(int)$row->gamefile_id);
            $last=(int)$row->last_sequence;
            if ($sequence===$last && $event===$row->last_event) return $this->snapshot($row);
            abort_unless($sequence===$last+1 && in_array($row->state,self::OPEN,true),409);

            $now=max(now('UTC')->timestamp,(int)$row->last_seen_epoch);
            $elapsed=$now-(int)$row->last_seen_epoch;
            $age=$now-(int)$row->started_at_epoch;
            $state=$row->state;
            $seconds=(int)$row->seconds;
            if ($age>=self::MAX_SESSION_SECONDS || ($state==='active' && $elapsed>self::LEASE_SECONDS)) {
                // A missing heartbeat never grants an unverified interval.
                $state='expired';
            } elseif ($state==='active' && in_array($event,['heartbeat','pause','end'],true)) {
                $credit=min($elapsed,self::MAX_SESSION_SECONDS-$seconds);
                if ($credit>0) {
                    // Same transaction/user lock as cumulative credit; no client timestamps.
                    // Half-open UTC epoch interval, retained under A2. A retry never inserts again.
                    DB::table('play_session_credits')->insert([
                        'session_id'=>$row->id,'sequence'=>$sequence,
                        'start_epoch'=>(int)$row->last_seen_epoch,
                        'end_epoch'=>(int)$row->last_seen_epoch+$credit,
                    ]);
                }
                $seconds+=$credit;
                $state=match($event) {'pause'=>'paused','end'=>'ended',default=>'active'};
            } elseif ($state==='paused' && in_array($event,['resume','end'],true)) {
                $state=$event==='resume'?'active':'ended';
            } else {
                abort(409);
            }
            $query->update(['seconds'=>$seconds,'state'=>$state,'last_sequence'=>$sequence,
                'last_event'=>$event,'last_seen_epoch'=>$now,'updated_at'=>now()]);
            return $this->snapshot($query->first());
        },3);
    }

    /** Page teardown or runtime interruption: terminal, idempotent and no unconfirmed time. */
    public function abandon(User $actor,string $key,int $generation,int $expectedFileId): array
    {
        $key=$this->key($key);
        return DB::transaction(function () use ($actor,$key,$generation,$expectedFileId) {
            $actor=$this->actor($actor,true);
            app(PlaytimeGeneration::class)->requireCurrent($actor,$generation);
            $query=$this->owned($actor)->where('session_key',$key);
            $row=$query->lockForUpdate()->first();
            abort_unless($row && (int)$row->gamefile_id===$expectedFileId,404);
            $this->file($actor,(int)$row->game_id,(int)$row->gamefile_id);
            if (!in_array($row->state,self::OPEN,true)) return $this->snapshot($row);
            // Do not credit the tail, even when a heartbeat was in flight at teardown.
            // A delayed normal mutation cannot revive this terminal row.
            $query->update(['state'=>'ended','last_sequence'=>min(4294967295,(int)$row->last_sequence+1),
                'last_event'=>'end','updated_at'=>now()]);
            return $this->snapshot($query->first());
        },3);
    }

    /** Separate automatic game/file totals; manual time never assigned to a file. */
    public function totals(User $actor,int $gameId): array
    {
        $actor=$this->actor($actor);
        Game::visibleTo($actor)->findOrFail($gameId);
        $rows=$this->owned($actor)->where('game_id',$gameId);
        $files=(clone $rows)->whereIn('gamefile_id',GamesFile::where('game_id',$gameId)->where('forbidden',0)->select('id'))
            ->groupBy('gamefile_id')->selectRaw('gamefile_id,SUM(seconds) AS seconds')->pluck('seconds','gamefile_id')
            ->map(fn($seconds)=>(int)$seconds)->all();
        return ['automatic_seconds'=>(int)$rows->sum('seconds'),'files'=>$files];
    }
}
