<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Own security metadata, never credential material or another account's identity. */
final class BackupPrivacy
{
    /** Caller must first authorize the existing normal or restricted privacy export. */
    public function records(User $subject): iterable
    {
        // DEV is intentionally allowed to run the pre-migration schema.
        if (!Schema::hasTable('backup_permission_audit')) return;
        $account=DB::table('users')->where('id',$subject->id)
            ->select('backup_token_created_at','backup_token_last_used_at','banned_at')
            ->selectRaw('backup_token_hash IS NOT NULL AS credential_present')->first();
        abort_unless($account!==null,404);
        $assigned=app(BackupPermission::class)->assigned($subject);
        if ($assigned || $account->credential_present || $account->backup_token_created_at!==null
            || $account->backup_token_last_used_at!==null) {
            yield ['kind'=>'backup_credential_metadata','permission_assigned'=>$assigned,
                'credential_present'=>(bool)$account->credential_present,
                'account_suspended'=>$account->banned_at!==null,
                'created_at'=>$account->backup_token_created_at,
                'last_used_at'=>$account->backup_token_last_used_at];
        }
        foreach (DB::table('backup_permission_audit')
            ->where(fn($q)=>$q->where('actor_id',$subject->id)->orWhere('target_user_id',$subject->id))
            ->select('id','actor_id','target_user_id','granted','created_at')->lazyById(100) as $row) {
            // Do not export global audit IDs or the counterpart's ID/name.
            yield ['kind'=>'backup_permission_event',
                'performed_by_me'=>(int)$row->actor_id===(int)$subject->id,
                'affected_me'=>(int)$row->target_user_id===(int)$subject->id,
                'action'=>$row->granted?'granted':'revoked','created_at'=>$row->created_at];
        }
    }
}
