<?php

namespace App\Services;

use App\Models\GamesFile;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;

final class MvPlayerSession
{
    private const PREFIX = 'mv-player:';

    public static function runtimeReady(): bool
    {
        return config('player.mv_runtime_enabled') === true
            && config('player.mv_runtime_ingress_verified') === true
            && config('session.driver') === 'database';
    }

    public function create(User $user, GamesFile $file, string $sessionId): array
    {
        Gate::forUser($user)->authorize('play', $file);
        abort_unless(self::runtimeReady(), 503);
        $ticket = bin2hex(random_bytes(32));
        $bridge = bin2hex(random_bytes(32));
        $record = ['user' => $user->id, 'file' => $file->id, 'bridge' => $bridge, 'session' => $sessionId, 'archive' => hash('sha256', $file->filename ?? ''),
            'generation' => app(PlaytimeGeneration::class)->current($user)];
        // Read-only, single archive capability; never a website/session credential.
        Cache::put(self::PREFIX.hash('sha256', $ticket), $record, now()->addHours(2));
        return ['ticket' => $ticket, 'bridge' => $bridge];
    }

    public function resolve(string $ticket, string $fileId): array
    {
        abort_unless(self::runtimeReady() && preg_match('/\A[a-f0-9]{64}\z/', $ticket) === 1, 404);
        $record = Cache::get(self::PREFIX.hash('sha256', $ticket));
        abort_unless(is_array($record) && (string) $record['file'] === $fileId, 404);
        abort_unless(config('session.driver') === 'database'
            && DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('id', $record['session'])->where('user_id', $record['user'])
                ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
                ->exists(), 404);
        $user = User::find($record['user']);
        $file = GamesFile::findOrFail($record['file']);
        abort_unless($user !== null && Gate::forUser($user)->allows('play', $file), 403);
        abort_unless(is_string($record['archive'] ?? null) && hash_equals($record['archive'], hash('sha256', $file->filename ?? '')), 404);
        return [$file, $record['bridge'], $record];
    }

    public function authorizeBridge(Request $request, string $fileId, ?string $closeTicket=null, ?string $closeBridge=null): int
    {
        [, $record] = $this->authenticatedLaunch($request,$fileId,$closeTicket,$closeBridge);
        return $record['generation'];
    }

    public function authorizeResource(Request $request, string $fileId): GamesFile
    {
        [$file] = $this->authenticatedLaunch($request,$fileId);
        return $file;
    }

    private function authenticatedLaunch(Request $request, string $fileId, ?string $closeTicket=null, ?string $closeBridge=null): array
    {
        $ticket = $closeTicket ?? $request->header('X-MV-Ticket', '');
        $bridge = $closeBridge ?? $request->header('X-MV-Bridge', '');
        [$file, $expected, $record] = $this->resolve($ticket, $fileId);
        abort_unless($request->user() !== null
            && (string) $request->user()->id === (string) $record['user']
            && hash_equals($record['session'], $request->session()->getId())
            && hash_equals($expected, $bridge), 403);
        abort_unless(is_int($record['generation'] ?? null),409);
        app(PlaytimeGeneration::class)->requireCurrent($request->user(),$record['generation']);
        return [$file, $record];
    }
}
