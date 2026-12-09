<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicit operator-only path, invoked by the independently guarded DEV CLI. */
final class DevBackupGrant
{
    public function change(string $name,bool $grant): array
    {
        if (!app()->runningInConsole() || app()->environment('production')
            || !preg_match('/\A[a-zA-Z0-9_.-]{1,64}\z/',$name)
            || config('backup.profile_enabled')!==true) throw new RuntimeException('DEV grant refused.');
        $db=DB::connection('mysql');
        return $db->transaction(function () use ($db,$name,$grant) {
            // Same order as the machine endpoint: epoch before account locks.
            if (!app(BackupRestoreEpoch::class)->matches($db,true)) throw new RuntimeException('DEV grant refused.');
            $permission=app(BackupPermission::class);
            $id=$permission->lockReservedId();
            if ($id===null) throw new RuntimeException('DEV grant refused.');
            $targets=User::query()->where('name',$name)->lockForUpdate()->get(['id','name','banned_at']);
            if ($targets->count()!==1 || $targets->first()->name!==$name) throw new RuntimeException('DEV grant refused.');
            $target=$targets->first();
            if ($grant && $target->isBanned()) throw new RuntimeException('DEV grant refused.');
            $rows=$db->table('permission_user')->where('permission_id',$id)->lockForUpdate()->get();
            if ($db->table('user_permission_role')->where('permission_id',$id)->exists()
                || $rows->count()>1 || $rows->contains(fn($row)=>(int)$row->user_id!==(int)$target->id
                    || $row->user_type!==User::class)) throw new RuntimeException('DEV grant refused.');
            $before=$rows->count()===1;
            if ($before!==$grant) {
                if ($grant) $target->givePermission($id);
                else $target->removePermission($id);
                $permission->recordOperatorChange($target,$before,$grant);
            }
            if ($before!==$grant) {
                $latest=$db->table('backup_permission_audit')->where('target_user_id',$target->id)
                    ->orderByDesc('id')->first(['actor_id','granted']);
                if (!$latest || $latest->actor_id!==null || (bool)$latest->granted!==$grant) {
                    throw new RuntimeException('DEV grant verification failed.');
                }
            }
            $count=$db->table('permission_user')->where('permission_id',$id)->count();
            if ($count!==($grant?1:0) || $permission->assigned($target)!==$grant
                || $db->table('user_permission_role')->where('permission_id',$id)->exists()) {
                throw new RuntimeException('DEV grant verification failed.');
            }
            return ['changed'=>$before!==$grant,'target_granted'=>$grant,'direct_grants'=>$count,
                'role_grants'=>0,'audit_written'=>$before!==$grant,'promotion_authorized'=>false];
        });
    }
}
