<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use App\Services\PlaytimeGeneration;
use App\Services\PlaytimeOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlaytimeController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless(config('library.enabled') === true && config('playtime.enabled') === true,501);
        abort_if($request->user()->isBanned(),403);
    }

    private function gameId(string $game): int
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,9}\z/',$game) && (int)$game<=4294967295,404);
        return (int)$game;
    }

    public function index(Request $request,PlaytimeOverview $overview)
    {
        $this->guard($request);
        abort_if(array_diff(array_keys($request->query()),['q','sort','page']),422);
        $validator=Validator::make($request->query(),[
            'q'=>['nullable','string','max:100','regex:/\\A[^\\x00-\\x1f\\x7f\\x{10000}-\\x{10ffff}]*\\z/u'],
            'sort'=>['nullable','in:automatic,manual,title'],
            'page'=>['nullable','integer','min:1','max:1000000'],
        ]);
        abort_if($validator->fails(),422);
        return response()->view('playtime.index',$overview->forUser($request->user(),$validator->validated()));
    }

    public function show(Request $request,string $game_id,ManualPlaytime $manual,PlaySessions $sessions)
    {
        $this->guard($request);
        return $this->form($request,$this->gameId($game_id),$manual,$sessions);
    }

    public function add(Request $request,string $game_id,ManualPlaytime $manual,PlaySessions $sessions)
    {
        return $this->show($request,$game_id,$manual,$sessions);
    }

    public function store(Request $request,string $game_id,ManualPlaytime $manual,PlaySessions $sessions)
    {
        $this->guard($request);
        $game=$this->gameId($game_id);
        $manual->get($request->user(),$game);
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['_token','hours','minutes','seconds','revision','generation']),422);
        try {
            $data=Validator::make($request->only(['hours','minutes','seconds','revision','generation']),[
                'hours'=>['required','integer','min:0','max:87600'],
                'minutes'=>['required','integer','min:0','max:59'],
                'seconds'=>['required','integer','min:0','max:59'],
                'revision'=>['required','integer','min:0','max:'.PHP_INT_MAX],
                'generation'=>['required','integer','min:0','max:'.PHP_INT_MAX],
            ])->validate();
            $manual->replace($request->user(),$game,[
                'seconds'=>(int)$data['hours']*3600+(int)$data['minutes']*60+(int)$data['seconds'],
                'revision'=>(int)$data['revision'],
            ],(int)$data['generation']);
        } catch (ValidationException $e) {
            $draft=[];
            foreach (['hours','minutes','seconds'] as $field) {
                $value=$request->input($field);
                if ((is_string($value)||is_int($value)) && preg_match('/\A[0-9]{1,6}\z/',(string)$value)) {
                    $draft[$field]=(string)$value;
                }
            }
            return $this->form($request,$game,$manual,$sessions,422,$draft,array_keys($e->errors()));
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()!==409) throw $e;
            return $this->form($request,$game,$manual,$sessions,409);
        }
        return redirect()->route('playtime.show',$game)->with('playtime_saved',true);
    }

    private function form(Request $request,int $game,ManualPlaytime $manual,PlaySessions $sessions,int $status=200,array $draft=[],array $invalidFields=[])
    {
        $generation=app(PlaytimeGeneration::class)->current($request->user());
        $state=$manual->get($request->user(),$game);
        $entry=Game::visibleTo($request->user())->findOrFail($game,['id','title','subtitle']);
        $totals=$sessions->totals($request->user(),$game);
        return response()->view('playtime.show',compact('state','entry','totals','status','draft','invalidFields','generation'),$status);
    }
}
