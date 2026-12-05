<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use App\Services\PlaytimeGeneration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class PlaytimeDataController extends Controller
{
    private function guard(Request $request,bool $session = false): void
    {
        abort_unless(config('library.enabled') === true && config('playtime.enabled') === true,404);
        abort_if($session && config('playtime.sessions_http_enabled') !== true,404);
        abort_unless($request->user(),401);
        abort_if($request->user()->isBanned(),403);
        // No private payload or session keys in URLs.
        abort_if($request->query() !== [],422);
    }

    private function payload(Request $request,array $fields): array
    {
        abort_unless($request->isJson(),415);
        $raw=$request->getContent();
        abort_if(strlen($raw)>4096,413);
        try {
            $data=json_decode($raw,false,16,JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            abort(422);
        }
        abort_unless($data instanceof \stdClass,422);
        $data=(array)$data;
        abort_unless(count($data)===count($fields) && !array_diff(array_keys($data),array_keys($fields)),422);
        foreach ($fields as $key=>$type) {
            abort_unless(array_key_exists($key,$data) && gettype($data[$key])===$type,422);
        }
        return $data;
    }

    private function gameId(string $game): int
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,9}\z/',$game) && (int)$game<=4294967295,404);
        return (int)$game;
    }

    public function privacy(Request $request,PlaytimePrivacy $privacy,PlaytimeGeneration $generation): JsonResponse
    {
        abort_if($request->query() !== [],422);
        return response()->json(['data'=>['generation'=>$generation->current($privacy->authorize($request->user()))]]);
    }

    public function erase(Request $request,PlaytimePrivacy $privacy): JsonResponse
    {
        abort_if($request->query() !== [],422);
        $input=$this->payload($request,['confirm'=>'boolean','generation'=>'integer']);
        abort_unless($input['confirm']===true && $input['generation']>=0,422);
        return response()->json(['data'=>['generation'=>$privacy->erase($request->user(),$input['generation'])]]);
    }

    public function export(Request $request,PlaytimePrivacy $privacy)
    {
        abort_unless($request->user(),401);
        abort_if($request->query() !== [],422);
        $actor=$privacy->authorize($request->user());
        $rows=$privacy->records($actor);
        $rows->rewind();
        return response()->streamDownload(function () use ($rows) {
            echo '[';
            $first=true;
            while ($rows->valid()) {
                if (!$first) echo ',';
                echo json_encode($rows->current(),JSON_THROW_ON_ERROR);
                $first=false;
                $rows->next();
            }
            echo ']';
        },'rmarchiv-playtime.json',['Content-Type'=>'application/json; charset=UTF-8']);
    }

    public function show(Request $request,string $game,ManualPlaytime $manual,PlaySessions $sessions): JsonResponse
    {
        $this->guard($request);
        $game=$this->gameId($game);
        $generation=app(PlaytimeGeneration::class)->current($request->user());
        $totals=$sessions->totals($request->user(),$game);
        return response()->json(['data'=>[
            'game_id'=>$game,
            'generation'=>$generation,
            'manual'=>$manual->get($request->user(),$game),
            'automatic_seconds'=>$totals['automatic_seconds'],
            'files'=>(object)$totals['files'],
        ]]);
    }

    public function manual(Request $request,string $game,ManualPlaytime $manual): JsonResponse
    {
        $this->guard($request);
        $game=$this->gameId($game);
        $input=$this->payload($request,['seconds'=>'integer','revision'=>'integer','generation'=>'integer']);
        try {
            $data=$manual->replace($request->user(),$game,['seconds'=>$input['seconds'],'revision'=>$input['revision']],$input['generation']);
        } catch (ValidationException $e) {
            // No private input in session flashes or response error details.
            return response()->json(['message'=>'Invalid input.'],422);
        }
        return response()->json(['data'=>$data]);
    }

    public function mvStart(Request $request,string $file,PlaySessions $sessions): JsonResponse
    {
        $generation=$this->authorizeMv($request,$file);
        return $this->startFor($request,$sessions,$this->gameId($file),null,$generation);
    }

    public function mvEvent(Request $request,string $file,PlaySessions $sessions): JsonResponse
    {
        $generation=$this->authorizeMv($request,$file);
        return $this->eventFor($request,$sessions,$this->gameId($file),$generation);
    }

    public function mvClose(Request $request,string $file,PlaySessions $sessions): JsonResponse
    {
        $this->guard($request,true);
        if ($request->hasHeader('X-MV-Ticket')) {
            $input=$this->payload($request,['session_key'=>'string','generation'=>'integer']);
            $generation=$this->authorizeMv($request,$file);
        } else {
            $input=$this->payload($request,['session_key'=>'string','generation'=>'integer','_token'=>'string','ticket'=>'string','bridge'=>'string']);
            $generation=$this->authorizeMv($request,$file,$input['ticket'],$input['bridge']);
        }
        abort_unless($input['generation']===$generation,409);
        return response()->json(['data'=>$sessions->abandon($request->user(),$input['session_key'],$generation,$this->gameId($file))]);
    }

    private function authorizeMv(Request $request,string $file,?string $ticket=null,?string $bridge=null): int
    {
        $this->guard($request,true);
        abort_unless(config('playtime.mv_tracking_enabled')===true,404);
        return app(\App\Services\MvPlayerSession::class)->authorizeBridge($request,$file,$ticket,$bridge);
    }

    public function start(Request $request,PlaySessions $sessions): JsonResponse
    {
        $this->guard($request,true);
        $launch=app(\App\Services\EasyRpgPlaytimeLaunch::class)->authorize($request);
        return $this->startFor($request,$sessions,$launch['file'],$launch['game']);
    }

    private function startFor(Request $request,PlaySessions $sessions,?int $file=null,?int $game=null,?int $generation=null): JsonResponse
    {
        $this->guard($request,true);
        $input=$this->payload($request,['game_id'=>'integer','gamefile_id'=>'integer','session_key'=>'string','generation'=>'integer']);
        abort_unless($input['game_id']>0 && $input['game_id']<=4294967295
            && $input['gamefile_id']>0 && $input['gamefile_id']<=4294967295,422);
        abort_unless(($file===null || $file===$input['gamefile_id']) && ($game===null || $game===$input['game_id']),404);
        abort_unless($generation===null || $generation===$input['generation'],409);
        return response()->json(['data'=>$sessions->start($request->user(),$input['game_id'],$input['gamefile_id'],$input['session_key'],$input['generation'])]);
    }

    public function event(Request $request,PlaySessions $sessions): JsonResponse
    {
        $this->guard($request,true);
        $launch=app(\App\Services\EasyRpgPlaytimeLaunch::class)->authorize($request);
        return $this->eventFor($request,$sessions,$launch['file']);
    }

    public function close(Request $request,PlaySessions $sessions): JsonResponse
    {
        $this->guard($request,true);
        // Beacon cannot set custom headers. Its exact alternate JSON shape still
        // passes the normal web CSRF middleware and the same launch authorization.
        if ($request->hasHeader('X-RM-Playtime-Launch')) {
            $input=$this->payload($request,['session_key'=>'string','generation'=>'integer']);
            $launch=app(\App\Services\EasyRpgPlaytimeLaunch::class)->authorize($request);
        } else {
            $input=$this->payload($request,['session_key'=>'string','generation'=>'integer','_token'=>'string','launch'=>'string']);
            $launch=app(\App\Services\EasyRpgPlaytimeLaunch::class)->authorize($request,$input['launch']);
        }
        return response()->json(['data'=>$sessions->abandon($request->user(),$input['session_key'],$input['generation'],$launch['file'])]);
    }

    private function eventFor(Request $request,PlaySessions $sessions,?int $file=null,?int $generation=null): JsonResponse
    {
        $this->guard($request,true);
        $input=$this->payload($request,['session_key'=>'string','sequence'=>'integer','event'=>'string','generation'=>'integer']);
        abort_unless($generation===null || $generation===$input['generation'],409);
        return response()->json(['data'=>$sessions->event($request->user(),$input['session_key'],$input['sequence'],$input['event'],$input['generation'],$file)]);
    }
}
