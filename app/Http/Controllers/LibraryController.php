<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\UserGameState;
use App\Services\PersonalLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LibraryController extends Controller
{
    private function guard(): void
    {
        abort_unless(config('library.enabled') === true,404);
        Gate::authorize('viewAny',UserGameState::class);
    }

    public function index(Request $request, PersonalLibrary $library)
    {
        $this->guard();
        $filters = $request->validate([
            'status'=>['nullable',Rule::in([...UserGameState::STATUSES,'none'])],
            'favorite'=>['nullable','in:1'],
            'q'=>['nullable','string','max:100','regex:/\A[^\x00-\x1f\x7f\x{10000}-\x{10ffff}]*\z/u'],
            'sort'=>['nullable','in:recent,oldest'],
        ]);
        return response()->view('library.index',$library->overview($request->user(),$filters)+['filters'=>$filters]);
    }

    public function year(Request $request,\App\Services\LibraryYearReview $review)
    {
        $this->guard();
        abort_if(array_diff(array_keys($request->query()),['year']),422);
        $year=$request->query('year',(string)now('UTC')->setTimezone(\App\Services\LibraryYearReview::TIMEZONE)->year);
        abort_unless(is_string($year) && preg_match('/\\A[0-9]{4}\\z/',$year),422);
        return response()->view('library.year',$review->forYear($request->user(),(int)$year));
    }

    public function resume(Request $request,string $save,\App\Services\LibraryResume $resume)
    {
        $this->guard();
        abort_unless($request->query()===[] && preg_match('/\\A[1-9][0-9]{0,9}\\z/',$save) && (int)$save<=4294967295,404);
        $target=$resume->launch($request->user(),(int)$save);
        return redirect()->route('player.run',['gamefileid'=>$target['file_id'],'load-game-id'=>$target['slot'],'resume-save-id'=>(int)$save]);
    }

    public function edit(Request $request, int $game, PersonalLibrary $library)
    {
        $this->guard();
        $state = $library->find($request->user(),$game);
        $entry = Game::visibleTo($request->user())->findOrFail($game,['id','title','subtitle']);
        return response()->view('library.edit',compact('state','entry')+['invalid'=>false]);
    }

    public function store(Request $request, int $game, PersonalLibrary $library)
    {
        $this->guard();
        $status = $request->input('status');
        $input = ['status'=>$status === '' ? null : $status,'favorite'=>$request->input('favorite',false),'note'=>$request->input('note')];
        abort_if(array_diff(array_keys($request->all()),['_token','status','favorite','note']),422);
        try {
            $library->save($request->user(),$game,$input);
        } catch (ValidationException $e) {
            // Do not flash private text to session or echo it in error JSON.
            if ($request->expectsJson()) return response()->json(['message'=>__('library.invalid')],422);
            $state = $library->find($request->user(),$game);
            $entry = Game::visibleTo($request->user())->findOrFail($game,['id','title','subtitle']);
            return response()->view('library.edit',compact('state','entry')+['invalid'=>true],422);
        }
        return redirect()->route('library.edit',$game)->with('library_saved',true);
    }

    public function mark(Request $request, int $game, PersonalLibrary $library)
    {
        $this->guard();
        abort_if(array_diff(array_keys($request->all()),['_token','field','value','return_to']),422);
        $field = $request->input('field');
        $value = $request->input('value');
        $target = $request->input('return_to');
        abort_unless(is_string($field) && is_string($value) && is_string($target) && strlen($target) <= 4096,422);
        // Only reconstruct known catalog routes; never redirect to a submitted URL.
        if ($target === '/games/'.$game) {
            $back = route('games.show',$game);
        } else {
            abort_unless(preg_match('~\A(/games(?:/index(?:/[a-z_.]+(?:/(?:asc|desc))?)?)?)(?:\?([^\x00-\x20\x7f#]*))?\z~D',$target,$parts),422);
            $path = explode('/',trim($parts[1],'/'));
            [$order,$direction] = \App\Support\GameListOrder::normalize($path[2] ?? 'title',$path[3] ?? 'asc');
            $query = Request::create($target,'GET');
            $filters = \App\Support\CatalogFilters::fromRequest($query)->values;
            $page = $query->query('page','1');
            abort_unless(is_string($page) && preg_match('/\A[1-9][0-9]{0,8}\z/D',$page),422);
            if ($page !== '1') $filters['page'] = $page;
            $back = count($path) === 1 ? route('games.index',$filters) :
                route('games.index.sorted',array_merge([$order,$direction],$filters));
        }
        $library->mark($request->user(),$game,$field,$value);
        return redirect()->to($back.'#library-marker-'.$game)->with('library_marker_saved',$game);
    }

    public function privacy(Request $request, PersonalLibrary $library)
    {
        Gate::authorize('export',UserGameState::class);
        abort_if(array_diff(array_keys($request->query()),['page']),422);
        return response()->view('library.privacy',['entries'=>$library->privacyEntries($request->user())]);
    }

    public function remove(Request $request, int $game, PersonalLibrary $library)
    {
        Gate::authorize('export',UserGameState::class);
        abort_if($request->query() !== [] || array_diff(array_keys($request->all()),['_token','confirm']),422);
        abort_unless($request->input('confirm') === '1',422);
        $library->remove($request->user(),$game);
        return redirect()->route(config('library.enabled') === true ? 'library.index' : 'library.privacy')->with('library_removed',true);
    }

    public function export(Request $request, PersonalLibrary $library)
    {
        Gate::authorize('export',UserGameState::class);
        abort_if($request->query() !== [],422);
        $rows = $library->export($request->user());
        $rows->rewind(); // authorize before sending headers
        return response()->streamDownload(function () use ($rows) {
            echo '[';
            $first = true;
            while ($rows->valid()) {
                if (!$first) echo ',';
                echo json_encode($rows->current(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $first = false;
                $rows->next();
            }
            echo ']';
        }, 'rmarchiv-library.json',['Content-Type'=>'application/json; charset=UTF-8']);
    }
}
