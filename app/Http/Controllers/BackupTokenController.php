<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BackupTokens;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class BackupTokenController extends Controller
{
    private function subject(Request $request): int
    {
        abort_unless(BackupTokens::enabled(),404);
        abort_unless($request->user() && (app()->environment('testing')
            || ($request->isSecure() && $request->getSchemeAndHttpHost()===rtrim(config('app.url'),'/'))),403);
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['_token']),422);
        return (int)$request->user()->id;
    }

    public function show(Request $request,BackupTokens $tokens): Response
    {
        return response()->view('auth.backup-token',['stage'=>'status']+$tokens->status($this->subject($request)));
    }

    public function rotate(Request $request,BackupTokens $tokens): Response
    {
        $token=$tokens->rotate($this->subject($request));
        // No redirect, flash, cookie, storage or secondary retrieval. Reject
        // ordinary browser resubmission using the old CSRF token.
        $request->session()->regenerateToken();
        return response()->view('auth.backup-token',['stage'=>'issued','issuedToken'=>$token]);
    }

    public function revoke(Request $request,BackupTokens $tokens): Response
    {
        $tokens->revoke($this->subject($request));
        $request->session()->regenerateToken();
        return redirect()->route('backup-token.show');
    }
}
