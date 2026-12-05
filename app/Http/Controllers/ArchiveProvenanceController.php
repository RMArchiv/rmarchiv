<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GamesFile;
use App\Services\ArchiveProvenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ArchiveProvenanceController extends Controller
{
    private const FIELDS=['kind','gamefile_id','source_label','source_url','evidence','original_name','source_date'];

    private function game(Request $request,string $id,ArchiveProvenance $service): Game
    {
        $actor=$service->authorize($request->user());
        abort_unless(preg_match('/\\A[1-9][0-9]{0,9}\\z/',$id) && (int)$id<=4294967295,404);
        return Game::visibleTo($actor)->findOrFail((int)$id);
    }

    private function sourceId(string $id): int
    {
        abort_unless(ctype_digit($id) && strlen($id)<=19 && (string)(int)$id===$id && (int)$id>0,404);
        return (int)$id;
    }

    public function index(Request $request,string $game,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        abort_if(array_diff(array_keys($request->query()),['page']),422);
        abort_if(Validator::make($request->query(),['page'=>['sometimes','required','integer','min:1','max:1000000']])->fails(),422);
        $sources=DB::table('archive_sources')->where('game_id',$entry->id)->orderByDesc('id')->paginate(20);
        $files=GamesFile::withTrashed()->whereGameId($entry->id)->whereIn('id',$sources->pluck('gamefile_id')->filter()->unique())->get();
        $originalStates=app(\App\Services\ArchiveOriginalEvidence::class)->states($sources->items(),$files);
        return response()->view('preservation.sources',['game'=>$entry,'sources'=>$sources,'originalStates'=>$originalStates]);
    }

    public function create(Request $request,string $game,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        abort_if($request->query()!==[],422);
        return $this->form($entry,null);
    }

    public function correct(Request $request,string $game,string $source,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        abort_if($request->query()!==[],422);
        $row=DB::table('archive_sources')->where('game_id',$entry->id)->where('id',$this->sourceId($source))->first();
        abort_unless($row,404);
        abort_if($row->withdrawn_at!==null,409);
        return $this->form($entry,$row);
    }

    private function form(Game $entry,?object $source)
    {
        $files=GamesFile::withTrashed()->whereGameId($entry->id)->orderBy('id')
            ->get(['id','release_version','forbidden','deleted_at']);
        return response()->view('preservation.source-form',['game'=>$entry,'source'=>$source,'files'=>$files]);
    }

    private function validateAction(Request $request,array $fields): void
    {
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),array_merge(['_token'],$fields)),422);
    }

    private function revision(Request $request): int
    {
        $v=Validator::make($request->only(['revision']),['revision'=>['required','integer','min:1','max:'.(PHP_INT_MAX-1)]]);
        abort_if($v->fails(),422);
        return (int)$v->validated()['revision'];
    }

    public function store(Request $request,string $game,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        $this->validateAction($request,self::FIELDS);
        $service->record($request->user(),(int)$entry->id,$request->only(self::FIELDS));
        return $this->done($entry);
    }

    public function replace(Request $request,string $game,string $source,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        $this->validateAction($request,array_merge(self::FIELDS,['revision','confirm']));
        abort_unless($request->input('confirm')==='1',422);
        $service->record($request->user(),(int)$entry->id,$request->only(self::FIELDS),$this->sourceId($source),$this->revision($request));
        return $this->done($entry);
    }

    public function review(Request $request,string $game,string $source,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        $this->validateAction($request,['revision','decision']);
        $decision=$request->input('decision');
        abort_unless(in_array($decision,['approve','reject'],true),422);
        $service->review($request->user(),(int)$entry->id,$this->sourceId($source),$decision==='approve',$this->revision($request));
        return $this->done($entry);
    }

    public function withdraw(Request $request,string $game,string $source,ArchiveProvenance $service)
    {
        $entry=$this->game($request,$game,$service);
        $this->validateAction($request,['revision','reason','confirm']);
        abort_unless($request->input('confirm')==='1' && is_string($request->input('reason')),422);
        $service->withdraw($request->user(),(int)$entry->id,$this->sourceId($source),$this->revision($request),$request->input('reason'));
        return $this->done($entry);
    }

    private function done(Game $game)
    {
        return redirect()->route('preservation.sources',$game->id)->with('archive_source_saved',true);
    }
}
