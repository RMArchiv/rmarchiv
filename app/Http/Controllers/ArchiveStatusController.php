<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ArchiveStatus;
use Illuminate\Http\Request;

final class ArchiveStatusController extends Controller
{
    public function show(Request $request,string $game,ArchiveStatus $status)
    {
        abort_unless(preg_match('/\\A[1-9][0-9]{0,9}\\z/',$game) && (int)$game<=4294967295,404);
        abort_if($request->query()!==[],422);
        return response()->view('preservation.status',$status->assess($request->user(),(int)$game));
    }
}
