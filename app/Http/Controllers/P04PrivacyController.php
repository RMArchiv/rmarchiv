<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\P04Privacy;
use App\Services\PlaytimeGeneration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class P04PrivacyController extends Controller
{
    public function show(Request $request,P04Privacy $privacy)
    {
        abort_if($request->query()!==[],422);
        $actor=$privacy->actor($request->user());
        return response()->view('library.all-privacy',[
            'generation'=>app(PlaytimeGeneration::class)->current($actor),
        ]);
    }

    public function export(Request $request,P04Privacy $privacy)
    {
        abort_if($request->query()!==[],422);
        $actor=$privacy->actor($request->user());
        $privacy->favoriteTableAvailable(); // Refuse inconsistent schema before streaming headers.
        $privacy->resourceCollectionTablesAvailable();
        $privacy->lostGameTablesAvailable();
        $rows=$privacy->records($actor);
        return response()->streamDownload(function () use ($rows) {
            foreach ($rows as $record) echo json_encode($record,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
            // A truncated stream must never look like a complete export.
            echo "{\"kind\":\"end\"}\n";
        },'rmarchiv-p04.ndjson',['Content-Type'=>'application/x-ndjson','X-Content-Type-Options'=>'nosniff']);
    }

    public function erase(Request $request,P04Privacy $privacy)
    {
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['_token','confirm','generation']),422);
        $input=Validator::make($request->only(['confirm','generation']),[
            'confirm'=>['required','in:1'],
            'generation'=>['required','integer','min:0','max:'.PHP_INT_MAX],
        ]);
        abort_if($input->fails(),422);
        try {
            $privacy->erase($request->user(),(int)$input->validated()['generation']);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            if ($request->expectsJson() || !in_array($e->getStatusCode(),[409,503],true)) throw $e;
            $actor=$privacy->actor($request->user());
            return response()->view('library.all-privacy',[
                'generation'=>app(PlaytimeGeneration::class)->current($actor),'failed'=>true,
            ],$e->getStatusCode());
        }
        return redirect()->route('library.all-privacy')->with('p04_erased',true);
    }
}
