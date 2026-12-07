<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\GamesFile;
use App\Models\User;

/**
 * A short-lived, explicitly selected DEV-only probe. It does not attest
 * ingress safety and never enables the public MV runtime or write bridges.
 */
final class DevMvQaProbe
{
    public const OWNER = 'RMArchiv-QA';
    public const TITLE = 'RMArchiv-QA-TEST genuine B1 MV ingress fixture';
    public const VERSION = 'RMArchiv-QA-TEST-MV-721';
    public const ARCHIVE = 'games/RMArchiv-QA-TEST-mv-b1-721.zip';

    public static function matches(User $user, GamesFile $file): bool
    {
        return $user->name === self::OWNER && !$user->isBanned() && $user->hasRole('owner')
            && (int) $file->user_id === (int) $user->id
            && $file->release_version === self::VERSION && $file->filename === self::ARCHIVE
            && $file->game()->where('title',self::TITLE)->where('internal_qa',1)
                ->where('user_id',$user->id)->whereNull('deleted_at')->exists();
    }

    public static function active(User $user, GamesFile $file): bool
    {
        $until = config('player.mv_dev_qa_probe_until');
        $id = config('player.mv_dev_qa_probe_file');
        $now = now()->timestamp;
        return config('app.url') === 'https://dev.rmarchiv.de'
            && InternalQaCommandEnvironment::refusal() === null
            && !app()->environment('production') && config('app.debug') === false
            && request()->getSchemeAndHttpHost() === 'https://dev.rmarchiv.de'
            && config('session.driver') === 'database'
            && config('player.mv_runtime_enabled') === false
            && config('player.mv_runtime_ingress_verified') === false
            && is_numeric($until) && ctype_digit((string)$until)
            && (int)$until > $now && (int)$until <= $now+1800
            && is_numeric($id) && ctype_digit((string)$id) && (int)$id === (int)$file->id
            && self::matches($user,$file);
    }
}
