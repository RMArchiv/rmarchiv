<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;

/** Aggregate-only post-migration check of the intentionally unarmed deployment. */
final class BackupDeploymentCheck
{
    /** Initial activation is intentionally distinct from the ordinary status check. */
    public static function allowsInitialActivation(array $receipt,bool $flagDisabled,bool $epochMatches): bool
    {
        return $flagDisabled && $epochMatches && ($receipt['schema_complete']??false)===true
            && ($receipt['reserved_permissions']??null)===1 && ($receipt['direct_grants']??null)===0
            && ($receipt['role_grants']??null)===0 && ($receipt['credential_metadata_rows']??null)===0
            && ($receipt['audit_rows']??null)===0 && ($receipt['epoch_rows']??null)===1
            && ($receipt['external_epoch_configured']??false)===true;
    }

    public function inspect(Connection $db): array
    {
        $columns=array_keys(BackupTokens::emptyMetadata());
        $schema=$db->getSchemaBuilder();
        $complete=$schema->hasColumns('users',$columns)
            && $schema->hasTable('backup_permission_audit')
            && $schema->hasTable('backup_restore_epoch');
        if (!$complete) return ['schema_complete'=>false,'unarmed'=>false];
        $permission=$db->table('user_permissions')->where('name',BackupPermission::NAME);
        $direct=$db->table('permission_user')->whereIn('permission_id',(clone $permission)->select('id'))->count();
        $roles=$db->table('user_permission_role')->whereIn('permission_id',(clone $permission)->select('id'))->count();
        $credentials=$db->table('users')->where(function ($query) use ($columns) {
            foreach ($columns as $column) $query->orWhereNotNull($column);
        })->count();
        $markers=$db->table('backup_restore_epoch')->count();
        $unconfirmed=$db->table('backup_restore_epoch')->where('id',1)
            ->whereNull('epoch')->whereNull('cleared_at')->count();
        $audit=$db->table('backup_permission_audit')->count();
        $permissionCount=$permission->count();
        $externalPresent=BackupRestoreEpoch::external()!==null;
        $disabled=config('backup.profile_enabled')===false;
        return [
            'schema_complete'=>true,'reserved_permissions'=>$permissionCount,
            'direct_grants'=>$direct,'role_grants'=>$roles,'credential_metadata_rows'=>$credentials,
            'audit_rows'=>$audit,'epoch_rows'=>$markers,'initial_unconfirmed_marker'=>$unconfirmed===1 && $markers===1,
            'external_epoch_configured'=>$externalPresent,'profile_disabled'=>$disabled,
            'unarmed'=>$permissionCount===1 && $direct===0 && $roles===0 && $credentials===0
                && $audit===0 && $markers===1 && $unconfirmed===1 && $disabled,
        ];
    }
}
