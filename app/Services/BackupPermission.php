<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BackupPermission
{
    public const NAME = 'backup';

    public function id(): ?int
    {
        $id=DB::table('user_permissions')->where('name',self::NAME)->value('id');
        return $id === null ? null : (int)$id;
    }

    /** Fresh exact direct Laratrust assignment, never role/wildcard/cache. */
    public function assigned(User $user): bool
    {
        return $user->permissions()->where('user_permissions.name',self::NAME)->exists();
    }

    public function allows(User $user): bool
    {
        return !$user->isBanned() && $this->assigned($user);
    }

    public function canManage(User $actor): bool
    {
        return !$actor->isBanned() && $actor->roles()->where('user_roles.name','owner')->exists()
            && ($actor->permissions()->where('user_permissions.name','admin-user')->exists()
                || $actor->roles()->whereHas('permissions',fn($query)=>$query->where('user_permissions.name','admin-user'))->exists());
    }

    /** Called under the target users-row lock, inside the assignment transaction. */
    public function recordChange(User $actor, User $target, bool $before, bool $after): void
    {
        if ($before === $after) return;
        abort_unless(DB::transactionLevel()>0 && $this->canManage($actor),403);
        // Clear all credential metadata on both edges. A later grant never
        // revives a revoked credential. No actual token issuance in this slice.
        DB::table('users')->where('id',$target->id)->update([
            'backup_token_hash'=>null,'backup_token_created_at'=>null,'backup_token_last_used_at'=>null,
        ]);
        DB::table('backup_permission_audit')->insert([
            'actor_id'=>$actor->id,'target_user_id'=>$target->id,'granted'=>$after,'created_at'=>now(),
        ]);
    }
}
