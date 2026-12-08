<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class BackupTokens
{
    public static function enabled(): bool
    {
        return config('backup.profile_enabled') === true
            && app(BackupRestoreEpoch::class)->matches(DB::connection());
    }

    private function actor(int $id, bool $lock=false): User
    {
        abort_unless(self::enabled(),404);
        if ($lock) app(BackupRestoreEpoch::class)->requireReady(true);
        $query=User::query();
        if ($lock) $query->lockForUpdate();
        $user=$query->findOrFail($id);
        abort_unless(app(BackupPermission::class)->allows($user),403);
        return $user;
    }

    public function status(int $id): array
    {
        $user=$this->actor($id);
        return [
            'active'=>$user->backup_token_hash!==null,
            'created'=>$user->backup_token_created_at,
            'lastUsed'=>$user->backup_token_last_used_at,
        ];
    }

    /** The raw value exists only in this request, not in models or sessions. */
    public function rotate(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $user=$this->actor($id,true);
            $token=bin2hex(random_bytes(32));
            DB::table('users')->where('id',$user->id)->update([
                'backup_token_hash'=>hash('sha256',$token),
                'backup_token_created_at'=>now(),
                'backup_token_last_used_at'=>null,
            ]);
            return $token;
        });
    }

    public function revoke(int $id): void
    {
        DB::transaction(function () use ($id) {
            $user=$this->actor($id,true);
            DB::table('users')->where('id',$user->id)->update(self::emptyMetadata());
        });
    }

    /**
     * Authenticate a machine independently of any web session. The account
     * lock serializes authorization with profile rotation, revoke and grants.
     * last-used records an authorized response, not completion of streaming.
     */
    public function download(#[\SensitiveParameter] ?string $authorization, callable $deliver): Response
    {
        abort_unless(self::enabled(),403);
        $digest=self::bearerDigest($authorization);
        unset($authorization);
        abort_unless($digest!==null,403);
        return DB::transaction(function () use ($digest,$deliver) {
            app(BackupRestoreEpoch::class)->requireReady(true);
            $user=User::query()->where('backup_token_hash',$digest)->lockForUpdate()->first();
            // Constant-time confirmation after indexed lookup, including miss.
            $stored=$user?->backup_token_hash ?? str_repeat('0',64);
            $matches=hash_equals($stored,$digest);
            abort_unless($user && $matches && $user->backup_token_created_at!==null
                && app(BackupPermission::class)->allows($user),403);
            $response=$deliver($user);
            if ($response->getStatusCode()===200) {
                DB::table('users')->where('id',$user->id)->update(['backup_token_last_used_at'=>now()]);
            }
            return $response;
        });
    }

    /** Only an exact 256-bit lowercase hex bearer is admitted to lookup. */
    public static function bearerDigest(#[\SensitiveParameter] ?string $authorization): ?string
    {
        if ($authorization===null || preg_match('/\A(?i:Bearer) ([a-f0-9]{64})\z/',$authorization,$parts)!==1) return null;
        return hash('sha256',$parts[1]);
    }

    public static function emptyMetadata(): array
    {
        return [
            'backup_token_hash'=>null,
            'backup_token_created_at'=>null,
            'backup_token_last_used_at'=>null,
        ];
    }
}
