<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\ArchiveProvenance;
use App\Services\LostGameRecoveryReview;
use App\Services\LostGameSearchRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class LostGameRecoveryReviewController extends Controller
{
    private function game(string $game): Game
    {
        abort_unless(preg_match('/\\A[1-9][0-9]{0,9}\\z/', $game) && (int) $game <= 4294967295, 404);
        return Game::catalogVisible(false)->findOrFail((int) $game);
    }

    public function index(Request $request, string $game, ArchiveProvenance $provenance)
    {
        LostGameSearchRegister::requireEnabled();
        $actor = $provenance->authorize($request->user());
        $pages = ['page', 'hint_page', 'source_page'];
        abort_if(array_diff(array_keys($request->query()), $pages), 422);
        $validator = Validator::make($request->query(), array_fill_keys($pages, ['sometimes','required','integer','min:1','max:1000000']));
        abort_if($validator->fails(), 422);
        $entry = $this->game($game);
        $current = DB::table('lost_game_search_events')->where('game_id', $entry->id)->orderByDesc('revision')->first(['id','revision','state']);
        $active = $current && $current->state === 'searching'
            && app(LostGameSearchRegister::class)->searchHasActors((int)$entry->id,(int)$current->revision);
        $history = DB::table('lost_game_recovery_reviews as review')
            ->join('lost_game_search_events as event','event.id','=','review.search_event_id')
            ->join('lost_game_recovery_hints as hint','hint.id','=','review.hint_id')
            ->where('event.game_id',$entry->id)->orderByDesc('review.id')
            ->paginate(25, ['review.id','review.hint_id','review.source_id','review.source_revision',
                'review.state','review.created_at','review.reviewed_at','review.proposed_by',
                'hint.submitted_by','event.revision','event.id as event_id'])
            ->appends($validator->validated());
        $actions = [];
        foreach ($history as $row) {
            $independent = $active && (int) $row->event_id === (int) $current->id
                && $row->state === 'pending' && $row->proposed_by !== null
                && (int) $row->proposed_by !== (int) $actor->id;
            $actions[$row->id] = [
                'reject' => $independent,
                'approve' => $independent && $row->submitted_by !== null && (int) $row->submitted_by !== (int) $actor->id,
            ];
        }
        $pending = $active && DB::table('lost_game_recovery_reviews')->where('search_event_id',$current->id)->where('state','pending')->exists();
        $hints = $sources = null;
        if ($active && !$pending) {
            $hints = DB::table('lost_game_recovery_hints')->where('search_event_id',$current->id)
                ->whereNotNull('submitted_by')->where('submitted_by','<>',$actor->id)
                ->orderByDesc('id')->paginate(25,['id','hint'],'hint_page')->appends($validator->validated());
            // These are candidates, not a fresh integrity verdict. The service
            // revalidates the selected revision and physical evidence on POST.
            $sources = DB::table('archive_sources as source')
                ->join('games_files as file','file.id','=','source.gamefile_id')
                ->where('source.game_id',$entry->id)->where('file.game_id',$entry->id)
                ->where('source.kind','original_file')->where('source.status','approved')
                ->whereNull('source.withdrawn_at')->whereNotNull('source.original_check_id')
                ->whereNotNull('source.recorded_by')->whereNotNull('source.reviewed_by')
                ->whereColumn('source.recorded_by','<>','source.reviewed_by')
                ->whereNull('file.deleted_at')->where('file.forbidden',0)
                ->orderByDesc('source.id')->paginate(25,['source.id','source.revision','source.source_label'],'source_page')
                ->appends($validator->validated());
        }
        return response()->view('preservation.lost-game-reviews', compact('entry','current','active','pending','history','actions','hints','sources'));
    }

    private function validated(Request $request, array $rules): array
    {
        abort_if($request->query() !== [] || array_diff(array_keys($request->all()), array_merge(['_token'],array_keys($rules))),422);
        $validator = Validator::make($request->all(),$rules);
        abort_if($validator->fails(),422);
        return $validator->validated();
    }

    public function propose(Request $request, string $game, ArchiveProvenance $provenance, LostGameRecoveryReview $service)
    {
        LostGameSearchRegister::requireEnabled();
        $actor = $provenance->authorize($request->user());
        $data = $this->validated($request,[
            'revision'=>['required','integer','min:1','max:4294967294'],
            'hint_id'=>['required','integer','min:1'],
            'source'=>['required','string','regex:/\\A[1-9][0-9]{0,18}:[1-9][0-9]{0,18}\\z/'],
            'confirm'=>['required','in:1'],
        ]);
        [$source,$revision] = explode(':',$data['source']);
        abort_unless((string)(int)$source === $source && (string)(int)$revision === $revision,422);
        $entry = $this->game($game);
        $service->propose($actor,(int)$entry->id,(int)$data['revision'],(int)$data['hint_id'],(int)$source,(int)$revision);
        return redirect()->route('preservation.lost-games.reviews',$entry->id)->with('lost_review_saved',true);
    }

    public function review(Request $request, string $game, string $review, ArchiveProvenance $provenance, LostGameRecoveryReview $service)
    {
        LostGameSearchRegister::requireEnabled();
        $actor = $provenance->authorize($request->user());
        abort_unless(ctype_digit($review) && (int)$review > 0 && (string)(int)$review === $review,404);
        $data = $this->validated($request,[
            'revision'=>['required','integer','min:1','max:4294967294'],
            'decision'=>['required','string','in:approve,reject'],
            'confirm'=>['required','in:1'],
        ]);
        $entry = $this->game($game);
        $service->review($actor,(int)$entry->id,(int)$data['revision'],(int)$review,$data['decision']==='approve');
        return redirect()->route('preservation.lost-games.reviews',$entry->id)->with('lost_review_saved',true);
    }
}
