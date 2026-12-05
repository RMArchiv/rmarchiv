<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use App\Models\UserGameState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class LibraryResume
{
    private const MAKERS=[2,3,9,11];
    private const ROOTS=['.\\/rpg_rt.ldb','.\\/rpg_rt.lmt'];

    private function candidates(User $actor,array $gameIds)
    {
        $indexes=DB::table('player_indexjson')->whereColumn('gamefile_id','f.id')->whereIn('key',self::ROOTS)
            ->groupBy('gamefile_id')->havingRaw('COUNT(*) = 2 AND COUNT(DISTINCT `key`) = 2')
            ->selectRaw('1');
        return DB::table('games_savegames as s')
            ->join('games_files as f','f.id','=','s.gamefile_id')
            ->join('games as g','g.id','=','f.game_id')
            ->where('s.user_id',$actor->id)->whereIn('f.game_id',$gameIds)
            ->whereIn('f.game_id',Game::visibleTo($actor)->select('games.id')->toBase())
            ->whereIn('g.maker_id',self::MAKERS)->where('f.extension','zip')
            ->whereNull('f.deleted_at')->where('f.forbidden',0)
            ->whereBetween('s.slot_id',[1,15])->whereExists($indexes)
            ->whereRaw('LEFT(CAST(s.save_data AS BINARY), 16) = ?',[base64_encode("\x0bLcfSaveData")])
            ->whereRaw('OCTET_LENGTH(s.save_data) BETWEEN 17 AND 65535')
            // Ambiguous historical duplicate slots are never auto-selected.
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('games_savegames as duplicate')
                ->whereColumn('duplicate.user_id','s.user_id')->whereColumn('duplicate.gamefile_id','s.gamefile_id')
                ->whereColumn('duplicate.slot_id','s.slot_id')->whereColumn('duplicate.id','<>','s.id'));
    }

    /** At most one metadata-qualified candidate per game, no payload returned. */
    public function forGames(User $actor,array $gameIds): array
    {
        if (!$gameIds) return [];
        Gate::forUser($actor)->authorize('viewAny',UserGameState::class);
        $ranked=$this->candidates($actor,$gameIds)
            ->select(['s.id as save_id','s.slot_id','s.updated_at','f.id as file_id','f.game_id','f.filename','f.release_version'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY f.game_id ORDER BY s.updated_at DESC, s.id DESC) AS position');
        $rows=DB::query()->fromSub($ranked,'resume_candidates')->where('position',1)->get();
        $result=[];
        foreach ($rows as $row) {
            $file=new GamesFile();
            $file->filename=$row->filename;
            if (!app(ArchiveLifecycle::class)->available($file)) continue;
            $result[(int)$row->game_id]=[
                'save_id'=>(int)$row->save_id,'slot'=>(int)$row->slot_id,
                'file_id'=>(int)$row->file_id,'version'=>$row->release_version,
            ];
        }
        return $result;
    }

    /** Metadata-qualified exact rows for the legacy save manager, not a promise of engine compatibility. */
    public function forFile(User $actor,GamesFile $file): array
    {
        if (!Gate::forUser($actor)->allows('viewAny',UserGameState::class)
            || !Gate::forUser($actor)->allows('play',$file)
            || !app(ArchiveLifecycle::class)->available($file)) return [];
        return $this->candidates($actor,[(int)$file->game_id])->where('f.id',$file->id)->pluck('s.id')
            ->map(fn($id)=>(int)$id)->all();
    }

    /** Revalidate the exact selection; never substitute a different slot or file. */
    public function launch(User $actor,int $saveId): array
    {
        $actor=User::findOrFail($actor->id);
        Gate::forUser($actor)->authorize('viewAny',UserGameState::class);
        $owned=DB::table('games_savegames')->where('user_id',$actor->id)->where('id',$saveId)->first(['gamefile_id']);
        abort_unless($owned,404);
        $file=GamesFile::findOrFail($owned->gamefile_id);
        Gate::forUser($actor)->authorize('play',$file);
        $save=$this->candidates($actor,[(int)$file->game_id])->where('s.id',$saveId)->where('f.id',$file->id)
            ->first(['s.slot_id','s.save_data','f.id as file_id']);
        abort_unless($save,404);
        $decoded=base64_decode($save->save_data,true);
        $map=is_string($decoded)?LcfResumeSave::mapId($decoded):null;
        abort_unless($map!==null,404);
        $roots=DB::table('player_indexjson')->where('gamefile_id',$file->id)->whereIn('key',self::ROOTS)
            ->limit(3)->get(['key','filename']);
        abort_unless($roots->count()===2 && $roots->pluck('key')->sort()->values()->all()===self::ROOTS,404);
        $paths=$roots->pluck('filename','key');
        $ldb=$paths[self::ROOTS[0]];
        $lmt=$paths[self::ROOTS[1]];
        abort_unless(is_string($ldb) && is_string($lmt)
            && strtolower(basename($ldb))==='rpg_rt.ldb' && strtolower(basename($lmt))==='rpg_rt.lmt'
            && dirname($ldb)===dirname($lmt),404);
        $reader=app(PlayerArchive::class);
        abort_unless(str_starts_with($reader->member($file->filename,$ldb),"\x0bLcfDataBase")
            && str_starts_with($reader->member($file->filename,$lmt),"\x0aLcfMapTree"),404);
        $mapKey=sprintf('.\\/map%04d.lmu',$map);
        $members=DB::table('player_indexjson')->where('gamefile_id',$file->id)->where('key',$mapKey)->limit(2)->pluck('filename');
        abort_unless($members->count()===1 && is_string($members[0])
            && strtolower(basename($members[0]))===sprintf('map%04d.lmu',$map)
            && dirname($members[0])===dirname($ldb)
            && str_starts_with($reader->member($file->filename,$members[0]),"\x0aLcfMapUnit"),404);
        return ['file_id'=>(int)$file->id,'slot'=>(int)$save->slot_id,'payload'=>base64_encode($decoded)];
    }
}
