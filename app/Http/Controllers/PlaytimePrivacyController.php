<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PlaytimeGeneration;
use App\Services\CommunityPlaytimeConsent;
use App\Services\PlaytimePrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlaytimePrivacyController extends Controller
{
    public function show(Request $request,PlaytimePrivacy $privacy,PlaytimeGeneration $generations)
    {
        return $this->page($request,$privacy,$generations);
    }

    public function erase(Request $request,PlaytimePrivacy $privacy,PlaytimeGeneration $generations)
    {
        $actor=$privacy->authorize($request->user());
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['_token','confirm','generation']),422);
        $validator=Validator::make($request->only(['confirm','generation']),[
            'confirm'=>['required','in:1'],
            'generation'=>['required','integer','min:0','max:'.PHP_INT_MAX],
        ]);
        if ($validator->fails()) {
            return $this->page($request,$privacy,$generations,422);
        }
        try {
            $privacy->erase($actor,(int)$validator->validated()['generation']);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()!==409) throw $e;
            return $this->page($request,$privacy,$generations,409);
        }
        return redirect()->route('playtime.privacy')->with('playtime_erased',true);
    }

    private function page(Request $request,PlaytimePrivacy $privacy,PlaytimeGeneration $generations,int $status=200)
    {
        abort_if($request->query()!==[],422);
        $actor=$privacy->authorize($request->user());
        $generation=$generations->current($actor);
        $consent=app(CommunityPlaytimeConsent::class)->get($actor);
        return response()->view('playtime.privacy',compact('generation','status','consent'),$status);
    }
}
