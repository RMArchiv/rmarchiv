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

    public function remove(Request $request, int $game, PersonalLibrary $library)
    {
        $this->guard();
        abort_unless($request->input('confirm') === '1',422);
        $library->remove($request->user(),$game);
        return redirect()->route('library.index')->with('library_removed',true);
    }

    public function export(Request $request, PersonalLibrary $library)
    {
        $this->guard();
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
