<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Internal advisory duplicate evidence; neither a download authorization nor an
 * archival identity decision. All queries are capped and all reviews append-only.
 */
final class ArchiveDuplicates
{
    public function authorize(User $actor): User
    {
        return app(ArchiveProvenance::class)->authorize($actor);
    }

    /**
     * Only the newest receipt for each file may qualify. Failed/stale
     * observations and conflicting references are excluded. A first reference
     * is explicitly only an observed starting value, not verified provenance.
     * Hashes are deliberately not selected into the public-facing result.
     */
    public function candidates(User $actor, int $page = 1): array
    {
        $actor=$this->authorize($actor);
        abort_unless($page>=1 && $page<=1000000,422);
        $latest=DB::table('archive_file_checks')->selectRaw('MAX(id) AS id')->groupBy('gamefile_id');
        $base=DB::table('archive_file_checks as c')
            ->joinSub($latest,'latest',fn($j)=>$j->on('latest.id','=','c.id'))
            ->join('games_files as f','f.id','=','c.gamefile_id')
            ->join('games as g','g.id','=','f.game_id')
            ->whereIn('c.status',['reference','matched'])
            ->whereNotNull('c.sha256')->whereNotNull('c.snapshot')
            ->where('c.byte_size','>',0)
            ->whereNull('f.deleted_at');
        // Respect the same game visibility as the existing internal archive view.
        $visible=Game::visibleTo($actor)->select('games.id');
        $base->whereIn('g.id',$visible);
        // Keep the entire query bounded: 20 hash/size groups per page,
        // up to 20 currently eligible files per group.
        $groups=(clone $base)->select('c.sha256','c.byte_size')
            ->groupBy('c.sha256','c.byte_size')->havingRaw('COUNT(DISTINCT c.gamefile_id) > 1')
            ->orderBy('c.sha256')->orderBy('c.byte_size')
            ->paginate(20,['*'],'page',$page);
        $items=[];
        foreach ($groups as $group) {
            $rows=(clone $base)->where('c.sha256',$group->sha256)->where('c.byte_size',$group->byte_size)
                ->orderBy('f.id')->limit(21)->get([
                    'c.id as receipt_id','c.gamefile_id as file_id','c.snapshot',
                    'c.checked_at','g.id as game_id','g.title as game_title',
                ]);
            $eligible=[];
            $files=GamesFile::withTrashed()->whereIn('id',$rows->pluck('file_id'))->get()->keyBy('id');
            foreach ($rows as $row) {
                $file=$files->get($row->file_id);
                if ($file && !$file->trashed() && $this->fresh($file,$row)) {
                    $eligible[]=$row;
                }
            }
            if (count($eligible)<2) continue;
            // Pairing uses fixed file-ID ordering, and never compares a row to itself.
            $eligible=collect($eligible)->sortBy('file_id')->values()->all();
            $histories=DB::table('archive_duplicate_reviews')
                ->whereIn('left_file_id',collect($eligible)->pluck('file_id'))
                ->whereIn('right_file_id',collect($eligible)->pluck('file_id'))
                ->orderByDesc('id')->get()
                ->groupBy(fn($row)=>$row->left_file_id.':'.$row->right_file_id);
            $pairs=[];
            foreach ($eligible as $leftIndex=>$left) {
                foreach (array_slice($eligible,$leftIndex+1) as $right) {
                    $history=$histories->get($left->file_id.':'.$right->file_id,collect());
                    $review=$history->first();
                    $current=$review && (int)$review->left_check_id===(int)$left->receipt_id
                        && (int)$review->right_check_id===(int)$right->receipt_id;
                    $pairs[]=['left'=>$left,'right'=>$right,'review'=>$review,'current'=>$current,'history'=>$history];
                }
            }
            $items[]=['pairs'=>$pairs,'truncated'=>$rows->count()>20];
        }
        return ['groups'=>$groups,'items'=>$items];
    }

    private function fresh(GamesFile $file, object $row): bool
    {
        // Reuse the canonical path and fingerprint rules from the fixity service;
        // never infer current content from historical hash metadata alone.
        return app(ArchiveFixity::class)->snapshotMatches($file,(string)$row->snapshot);
    }

    public function review(User $actor, int $leftId, int $rightId, array $input): void
    {
        $actor=$this->authorize($actor);
        abort_unless($leftId>0 && $rightId>$leftId && $rightId<=4294967295,404);
        abort_if(array_diff(array_keys($input),['left_check_id','right_check_id','revision','decision','reason','confirm']),422);
        $validator=Validator::make($input,[
            'left_check_id'=>['required','integer','min:1'],
            'right_check_id'=>['required','integer','min:1'],
            'revision'=>['required','integer','min:0'],
            'decision'=>['required','in:same_content,distinct_release,needs_investigation'],
            'reason'=>['required','string','max:500'],
            'confirm'=>['required','in:1'],
        ]);
        abort_if($validator->fails(),422);
        $data=$validator->validated();
        $reason=trim($data['reason']);
        abort_unless($reason!=='' && preg_match('/[\x00-\x1f\x7f\x{10000}-\x{10ffff}]/u',$reason)===0,422);
        DB::transaction(function () use ($actor,$leftId,$rightId,$data,$reason) {
            $files=GamesFile::withTrashed()->whereIn('id',[$leftId,$rightId])->orderBy('id')->lockForUpdate()->get();
            abort_unless($files->count()===2 && $files->every(fn($f)=>!$f->trashed()),409);
            foreach ($files as $file) {
                Game::visibleTo($actor)->findOrFail($file->game_id);
            }
            $checks=[];
            foreach ($files as $file) {
                $check=DB::table('archive_file_checks')->where('gamefile_id',$file->id)->orderByDesc('id')->first();
                abort_unless($check && in_array($check->status,['reference','matched'],true)
                    && $check->sha256!==null && $check->byte_size>0 && $check->snapshot!==null
                    && $this->fresh($file,$check),409);
                $checks[]=$check;
            }
            abort_unless($checks[0]->sha256===$checks[1]->sha256
                && (int)$checks[0]->byte_size===(int)$checks[1]->byte_size
                && (int)$checks[0]->id===(int)$data['left_check_id']
                && (int)$checks[1]->id===(int)$data['right_check_id'],409);
            $previous=DB::table('archive_duplicate_reviews')->where('left_file_id',$leftId)
                ->where('right_file_id',$rightId)->orderByDesc('id')->first();
            abort_unless((int)($previous->revision??0)===(int)$data['revision'],409);
            DB::table('archive_duplicate_reviews')->insert([
                'left_file_id'=>$leftId,'right_file_id'=>$rightId,
                'left_check_id'=>$checks[0]->id,'right_check_id'=>$checks[1]->id,
                'decision'=>$data['decision'],'reason'=>$reason,
                'revision'=>(int)$data['revision']+1,'recorded_by'=>$actor->id,'created_at'=>now(),
            ]);
        },3);
    }
}
