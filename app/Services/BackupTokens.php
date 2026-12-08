<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BackupTokens
{
    public static function enabled(): bool
    {
        return config('backup.profile_enabled') === true;
    }

    private function actor(int $id, bool $lock=false): User
    {
        abort_unless(self::enabled(),404);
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

    public static function emptyMetadata(): array
    {
        return [
            'backup_token_hash'=>null,
            'backup_token_created_at'=>null,
            'backup_token_last_used_at'=>null,
        ];
    }
}
