<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\CommunityPlaytimeConsent;
use App\Services\PlaytimePrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CommunityPlaytimeConsentController extends Controller
{
    public function store(Request $request,CommunityPlaytimeConsent $consents)
    {
        $actor=app(PlaytimePrivacy::class)->authorize($request->user());
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['_token','intent','confirm','revision','policy_version','generation']),422);
        $validator=Validator::make($request->only(['intent','confirm','revision','policy_version','generation']),[
            'intent'=>['required','in:enable,revoke'],
            'confirm'=>['required_if:intent,enable','in:1'],
            'revision'=>['required','integer','min:0','max:'.PHP_INT_MAX],
            'policy_version'=>['required','integer','min:1','max:4294967295'],
            'generation'=>['required','integer','min:0','max:'.PHP_INT_MAX],
        ]);
        if ($validator->fails()) abort(422);
        $input=$validator->validated();
        try {
            $consents->replace($actor,$input['intent']==='enable',(int)$input['revision'],(int)$input['policy_version'],(int)$input['generation']);
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode()!==409) throw $e;
            return redirect()->route('playtime.privacy')->with('community_consent_conflict',true);
        }
        return redirect()->route('playtime.privacy')->with('community_consent_saved',true);
    }
}
