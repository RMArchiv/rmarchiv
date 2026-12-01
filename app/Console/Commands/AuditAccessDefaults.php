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

        $resources = DB::table('resources')->where('content_type', '!=', 'url');
        $this->line(json_encode([
            'local_resource_records' => (clone $resources)->count(),
            'outside_resources_prefix' => (clone $resources)->where('content_path', 'not like', 'resources/%')->count(),
            'nested_resource_paths' => (clone $resources)->where('content_path', 'like', 'resources/%/%')->count(),
        ], JSON_THROW_ON_ERROR));

        $this->line(json_encode([
            'archive_extensions' => (clone $files)->select('extension')->selectRaw('count(*) as total')->groupBy('extension')->orderByDesc('total')->get(),
            'max_archive_bytes' => (clone $files)->max('filesize'),
        ], JSON_THROW_ON_ERROR));

        $withdrawn = ['withdrawn_archives' => 0, 'original_available' => 0, 'original_unavailable' => 0];
        $lifecycle = app(\App\Services\ArchiveLifecycle::class);
        \App\Models\GamesFile::onlyTrashed()->chunkById(200, function ($files) use (&$withdrawn, $lifecycle) {
            foreach ($files as $file) {
                $withdrawn['withdrawn_archives']++;
                $withdrawn[$lifecycle->available($file) ? 'original_available' : 'original_unavailable']++;
            }
        });
        $this->line(json_encode($withdrawn, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
