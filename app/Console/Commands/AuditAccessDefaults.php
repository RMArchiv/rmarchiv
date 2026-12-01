<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditAccessDefaults extends Command
{
    protected $signature = 'security:audit-access-defaults';
    protected $description = 'Read-only audit of registration roles and archive path prefixes (no user data or filenames)';

    public function handle(): int
    {
        $roles = DB::table('user_roles')->orderBy('id')->get(['id', 'name']);
        foreach ($roles as $role) {
            $permissions = DB::table('user_permission_role')
                ->join('user_permissions', 'user_permissions.id', '=', 'user_permission_role.permission_id')
                ->where('role_id', $role->id)->orderBy('user_permissions.name')->pluck('user_permissions.name');
            $this->line(json_encode(['id' => $role->id, 'name' => $role->name, 'permissions' => $permissions], JSON_THROW_ON_ERROR));
        }

        $files = DB::table('games_files')->whereNull('deleted_at');
        $this->line(json_encode([
            'active_archives' => (clone $files)->count(),
            'outside_games_prefix' => (clone $files)->where(function ($query) {
                $query->whereNull('filename')->orWhere('filename', 'not like', 'games/%');
            })->count(),
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
