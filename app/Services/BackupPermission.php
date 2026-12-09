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

    /** Shared serialization for administrative changes to the reserved permission. */
    public function lockReservedId(): ?int
    {
        abort_unless(DB::transactionLevel()>0,403);
        $ids=DB::table('user_permissions')->where('name',self::NAME)->lockForUpdate()->pluck('id');
        abort_if($ids->count()>1,409);
        return $ids->isEmpty()?null:(int)$ids->first();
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
        $this->persistChange($actor->id,$target,$after);
    }

    /** Operator CLI has no web actor. Use the existing nullable actor field honestly. */
    public function recordOperatorChange(User $target,bool $before,bool $after): void
    {
        abort_unless(app()->runningInConsole() && DB::transactionLevel()>0,403);
        if ($before!==$after) $this->persistChange(null,$target,$after);
    }

    private function persistChange(?int $actorId,User $target,bool $after): void
    {
        // Both grant edges invalidate old credentials.
        DB::table('users')->where('id',$target->id)->update(BackupTokens::emptyMetadata());
        DB::table('backup_permission_audit')->insert([
            'actor_id'=>$actorId,'target_user_id'=>$target->id,'granted'=>$after,'created_at'=>now(),
        ]);
    }
}
