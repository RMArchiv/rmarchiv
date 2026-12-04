<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ArchiveDuplicates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ArchiveDuplicatesController extends Controller
{
    public function index(Request $request, ArchiveDuplicates $service)
    {
        $service->authorize($request->user());
        abort_if(array_diff(array_keys($request->query()),['page']),422);
        $validator=Validator::make($request->query(),[
            'page'=>['sometimes','required','integer','min:1','max:1000000'],
        ]);
        abort_if($validator->fails(),422);
        $page=(int)($validator->validated()['page']??1);
        return response()->view('preservation.duplicates',$service->candidates($request->user(),$page));
    }

    public function review(Request $request, string $left, string $right, ArchiveDuplicates $service)
    {
        $service->authorize($request->user());
        abort_if($request->query()!==[] || !ctype_digit($left) || !ctype_digit($right)
            || strlen($left)>10 || strlen($right)>10,404);
        $service->review($request->user(),(int)$left,(int)$right,
            $request->except('_token'));
        return redirect()->route('preservation.duplicates')->with('duplicate_saved',true);
    }
}
