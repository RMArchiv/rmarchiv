<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GamesFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;

/** Private capability bound to the authenticated browser session and exact player version. */
final class EasyRpgPlaytimeLaunch
{
    public function issue(Request $request, GamesFile $file): string
    {
        return Crypt::encryptString(json_encode([
            'purpose'=>'easyrpg-playtime',
            'user'=>(int)$request->user()->id,
            'session'=>hash('sha256',$request->session()->getId()),
            'game'=>(int)$file->game_id,
            'file'=>(int)$file->id,
            'expires'=>now('UTC')->timestamp+PlaySessions::MAX_SESSION_SECONDS,
        ],JSON_THROW_ON_ERROR));
    }

    /** Authentication and CSRF are independent prerequisites; no client-supplied duration. */
    public function authorize(Request $request, ?string $closeToken=null): array
    {
        abort_unless(config('playtime.easyrpg_tracking_enabled')===true,404);
        $token=$closeToken ?? $request->header('X-RM-Playtime-Launch','');
        abort_unless(is_string($token) && strlen($token)>0 && strlen($token)<=2048,404);
        try {
            $data=json_decode(Crypt::decryptString($token),true,8,JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(404);
        }
        abort_unless(is_array($data) && ($data['purpose']??null)==='easyrpg-playtime'
            && ($data['user']??null)===(int)$request->user()->id
            && is_string($data['session']??null)
            && hash_equals($data['session'],hash('sha256',$request->session()->getId()))
            && is_int($data['game']??null) && is_int($data['file']??null)
            && is_int($data['expires']??null) && $data['expires']>now('UTC')->timestamp,404);
        return $data;
    }
}
