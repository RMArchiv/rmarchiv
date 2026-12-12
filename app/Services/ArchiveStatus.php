<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use App\Support\HistoricalGameLinks;
use Illuminate\Support\Facades\DB;

/** Internal assessment, never an assertion of playability or download rights. */
final class ArchiveStatus
{
    public function assess(User $actor,int $gameId): array
    {
        $actor=app(ArchiveProvenance::class)->authorize($actor);
        $game=Game::visibleTo($actor)->with('catalogDevelopers')->findOrFail($gameId);
        $files=GamesFile::withTrashed()->whereGameId($gameId)->get();
        $current=$files->reject(fn($file)=>$file->trashed());
        $approved=DB::table('archive_sources')->where('game_id',$gameId)->where('status','approved')->whereNull('withdrawn_at');
        $originalSources=(clone $approved)->where('kind','original_file')->whereNotNull('gamefile_id')->get();
        $originalStates=app(ArchiveOriginalEvidence::class)->states($originalSources,$files);
        $available=0;
        $original=in_array('bound',$originalStates,true);
        $storage=app(ArchiveLifecycle::class);
        foreach ($files as $file) {
            // Existence checks for internal reviewers only. Never count restricted files as available.
            $present=$storage->available($file);
            if ($present && !$file->trashed() && (int)$file->forbidden===0) $available++;
        }
        $date=(string)$game->release_date;
        $validDate=preg_match('/\\A(\\d{4})-(\\d{2})-(\\d{2})\\z/',$date,$m)
            && (int)$m[1]>=1900 && (int)$m[1]<=2100 && checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
        $hasScreens=DB::table('screenshots')->where('game_id',$gameId)->whereBetween('screenshot_id',[1,16])->exists();
        $hasLink=collect(HistoricalGameLinks::forGame($game))->contains(fn($url)=>is_string($url));
        $checks=app(ArchiveFixity::class)->assessments($files);
        $integrity=$files->isEmpty()?'not_applicable':(collect($checks)->every(fn($row)=>$row['state']==='matched')?'fulfilled':'unknown');
        $criteria=[
            'original'=>$original?'fulfilled':($files->isEmpty()?'missing':'unknown'),
            'description'=>trim((string)$game->desc_md)!==''?'fulfilled':'missing',
            'screenshots'=>$hasScreens?'fulfilled':'missing',
            'developers'=>$game->catalogDevelopers->isNotEmpty()?'fulfilled':'missing',
            'release_date'=>$validDate?'fulfilled':'unknown',
            'integrity'=>$integrity,
            'sources'=>($hasLink || (clone $approved)->exists())?'fulfilled':'unknown',
            'versions'=>$current->isEmpty()?'not_applicable':($current->every(fn($file)=>trim((string)$file->release_version)!=='')?'fulfilled':'unknown'),
        ];
        $applicable=count(array_filter($criteria,fn($state)=>$state!=='not_applicable'));
        $fulfilled=count(array_filter($criteria,fn($state)=>$state==='fulfilled'));
        return ['criteria'=>$criteria,'fulfilled'=>$fulfilled,'applicable'=>$applicable,
            'available_files'=>$available,'checks'=>$checks,'assessed_at'=>now()->toIso8601String(),'title'=>$game->title,'game_id'=>$gameId,
            'lost_game_moderation_available'=>config('preservation.lost_game_register_enabled') === true && !(bool) $game->nsfw && !(bool) $game->internal_qa];
    }
}
