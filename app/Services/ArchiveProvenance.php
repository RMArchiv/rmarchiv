<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\User;
use App\Support\HistoricalGameLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ArchiveProvenance
{
    public function authorize(User $actor): User
    {
        $fresh=User::findOrFail($actor->id);
        abort_unless(!$fresh->isBanned() && $fresh->hasRole(['admin','owner']),403);
        return $fresh;
    }

    public function record(User $actor,int $gameId,array $input,?int $previous=null,?int $revision=null): int
    {
        $actor=$this->authorize($actor);
        $rules=[
            'kind'=>['required','in:website,release,original_file,other'],
            'gamefile_id'=>['nullable','integer','min:1','max:4294967295','required_if:kind,original_file'],
            'source_label'=>['required','string','max:255'],
            'source_url'=>['nullable','string','max:2048'],
            'evidence'=>['required','string','max:4000'],
            'original_name'=>['nullable','string','max:255','required_if:kind,original_file'],
            'source_date'=>['nullable','date_format:Y-m-d','after_or_equal:1900-01-01','before_or_equal:today'],
        ];
        abort_if(array_diff(array_keys($input),array_keys($rules)),422);
        $v=Validator::make($input,$rules);
        abort_if($v->fails(),422);
        $data=$v->validated();
        foreach (['source_label','evidence','original_name'] as $key) {
            if (isset($data[$key])) {
                $data[$key]=trim($data[$key]);
                abort_if($data[$key]==='' || preg_match('/[\\x00-\\x08\\x0b\\x0c\\x0e-\\x1f\\x7f\\x{10000}-\\x{10ffff}]/u',$data[$key])!==0,422);
            }
        }
        if (isset($data['original_name'])) abort_if(str_contains($data['original_name'],'/') || str_contains($data['original_name'],'\\') || preg_match('/[\\r\\n\\t]/',$data['original_name']),422);
        if (isset($data['source_url']) && $data['source_url']!=='') {
            $data['source_url']=HistoricalGameLinks::httpUrl($data['source_url']);
            abort_unless($data['source_url'] && preg_match('/[\\x{10000}-\\x{10ffff}]/u',$data['source_url'])===0,422);
        }
        return DB::transaction(function () use ($actor,$gameId,$data,$previous,$revision) {
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $file=!empty($data['gamefile_id']) ? GamesFile::withTrashed()->where('game_id',$gameId)->lockForUpdate()->findOrFail($data['gamefile_id']) : null;
            $observation=$data['kind']==='original_file' && $file
                ? app(ArchiveOriginalEvidence::class)->currentMatch($file) : null;
            if ($previous!==null) {
                $row=$this->current($gameId,$previous,$revision);
                abort_unless($row->withdrawn_at===null,409);
                $this->withdrawRow($actor,$row,'superseded');
            }
            return DB::table('archive_sources')->insertGetId(array_merge($data,[
                'game_id'=>$gameId,'supersedes_id'=>$previous,'recorded_by'=>$actor->id,'status'=>'pending','visibility'=>'private',
                'original_check_id'=>$observation->id??null,
                'created_at'=>now(),'updated_at'=>now(),
            ]));
        },3);
    }

    public function review(User $actor,int $gameId,int $sourceId,bool $approve,int $revision=1): void
    {
        $actor=$this->authorize($actor);
        DB::transaction(function () use ($actor,$gameId,$sourceId,$approve,$revision) {
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $row=$this->current($gameId,$sourceId,$revision);
            abort_unless($row->withdrawn_at===null && $row->status==='pending',409);
            abort_if((int)$row->recorded_by===(int)$actor->id,403);
            if ($approve && $row->kind==='original_file' && $row->original_check_id!==null) {
                $file=GamesFile::withTrashed()->where('game_id',$gameId)->lockForUpdate()->findOrFail($row->gamefile_id);
                $binding=app(ArchiveOriginalEvidence::class);
                $bound=DB::table('archive_file_checks')->where('id',$row->original_check_id)->first();
                abort_unless($binding->matches($file,$bound,$binding->currentMatch($file)),409);
            }
            DB::table('archive_sources')->where('id',$sourceId)->update([
                'status'=>$approve?'approved':'rejected','reviewed_by'=>$actor->id,'reviewed_at'=>now(),'updated_at'=>now(),'revision'=>$revision+1,
            ]);
        },3);
    }

    private function current(int $gameId,int $sourceId,?int $revision): object
    {
        $row=DB::table('archive_sources')->where('game_id',$gameId)->where('id',$sourceId)->lockForUpdate()->first();
        abort_unless($row,404);
        abort_unless($revision!==null && $revision>=1 && $revision<PHP_INT_MAX && (int)$row->revision===$revision,409);
        return $row;
    }

    private function withdrawRow(User $actor,object $row,string $reason): void
    {
        DB::table('archive_sources')->where('id',$row->id)->update([
            'withdrawn_by'=>$actor->id,'withdrawn_at'=>now(),'withdrawal_reason'=>$reason,
            'visibility'=>'private','revision'=>(int)$row->revision+1,'updated_at'=>now(),
        ]);
    }

    public function withdraw(User $actor,int $gameId,int $sourceId,int $revision,string $reason): void
    {
        $actor=$this->authorize($actor);
        $reason=trim($reason);
        abort_unless($reason!=='' && mb_strlen($reason)<=500 && preg_match('/[\\x00-\\x1f\\x7f\\x{10000}-\\x{10ffff}]/u',$reason)===0,422);
        DB::transaction(function () use ($actor,$gameId,$sourceId,$revision,$reason) {
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $row=$this->current($gameId,$sourceId,$revision);
            abort_unless($row->withdrawn_at===null,409);
            $this->withdrawRow($actor,$row,$reason);
        },3);
    }
}
