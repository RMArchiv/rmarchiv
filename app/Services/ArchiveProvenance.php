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

    public function record(User $actor,int $gameId,array $input): int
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
        if (!empty($data['source_url'])) {
            $data['source_url']=HistoricalGameLinks::httpUrl($data['source_url']);
            abort_unless($data['source_url'],422);
        }
        return DB::transaction(function () use ($actor,$gameId,$data) {
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            if (!empty($data['gamefile_id'])) GamesFile::withTrashed()->where('game_id',$gameId)->lockForUpdate()->findOrFail($data['gamefile_id']);
            return DB::table('archive_sources')->insertGetId(array_merge($data,[
                'game_id'=>$gameId,'recorded_by'=>$actor->id,'status'=>'pending','visibility'=>'private',
                'created_at'=>now(),'updated_at'=>now(),
            ]));
        },3);
    }

    public function review(User $actor,int $gameId,int $sourceId,bool $approve): void
    {
        $actor=$this->authorize($actor);
        DB::transaction(function () use ($actor,$gameId,$sourceId,$approve) {
            Game::visibleTo($actor)->lockForUpdate()->findOrFail($gameId);
            $row=DB::table('archive_sources')->where('game_id',$gameId)->where('id',$sourceId)->lockForUpdate()->first();
            abort_unless($row,404);
            abort_unless($row->status==='pending',409);
            DB::table('archive_sources')->where('id',$sourceId)->update([
                'status'=>$approve?'approved':'rejected','reviewed_by'=>$actor->id,'reviewed_at'=>now(),'updated_at'=>now(),
            ]);
        },3);
    }
}
