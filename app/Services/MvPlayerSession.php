<?php

namespace App\Services;

use App\Models\GamesFile;
use App\Models\PlayerIndexjson;
use App\Models\User;
use App\Support\DevMvQaProbe;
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

    /** Select exactly the same legacy first row for launch and subsequent reads. */
    public static function index(GamesFile $file): PlayerIndexjson
    {
        return PlayerIndexjson::whereGamefileId($file->id)->orderBy('id')->firstOrFail();
    }

    private static function rootIdentity(PlayerIndexjson $index): string
    {
        abort_unless(is_string($index->value),404);
        return hash('sha256',json_encode([(int)$index->id,$index->value],JSON_THROW_ON_ERROR));
    }

    public function create(User $user, GamesFile $file, string $sessionId, ?PlayerIndexjson $index = null): array
    {
        Gate::forUser($user)->authorize('play', $file);
        $scope = self::runtimeReady() ? 'normal' : (DevMvQaProbe::active($user,$file) ? 'dev-probe' : null);
        abort_unless($scope !== null, 503);
        $index ??= self::index($file);
        abort_unless((int)$index->gamefile_id === (int)$file->id,404);
        $root = self::rootIdentity($index);
        abort_unless(hash_equals($root,self::rootIdentity(self::index($file))),404);
        // Pin the canonical original before checking its entry point. Do not
        // issue a launch if the archive changes during this read.
        $fixity = app(ArchiveFixity::class);
        $snapshot = $fixity->snapshot($file);
        abort_unless(is_string($snapshot),404);
        app(PlayerArchive::class)->member($file->filename, $index->value.'index.html');
        abort_unless($fixity->snapshotMatches($file,$snapshot),404);
        $ticket = bin2hex(random_bytes(32));
        $bridge = bin2hex(random_bytes(32));
        $record = ['user' => $user->id, 'file' => $file->id, 'bridge' => $bridge, 'session' => $sessionId, 'archive' => hash('sha256', $file->filename ?? ''),
            'generation' => app(PlaytimeGeneration::class)->current($user), 'scope' => $scope, 'root' => $root, 'archive_snapshot' => $snapshot];
        // Read-only, single archive capability; never a website/session credential.
        $expires = now();
        $expires->setTimestamp($expires->timestamp + 7200);
        if ($scope === 'dev-probe') {
            $record['probe_until'] = (int) config('player.mv_dev_qa_probe_until');
            $expires = now()->setTimestamp($record['probe_until']);
        }
        // Cache TTL is housekeeping, not the authorization boundary. A
        // retained or restored cache entry must not extend a launch's lifetime.
        $record['expires_at'] = $expires->timestamp;
        Cache::put(self::PREFIX.hash('sha256', $ticket), $record, $expires);
        return ['ticket' => $ticket, 'bridge' => $bridge];
    }

    public function resolve(string $ticket, string $fileId): array
    {
        abort_unless(config('session.driver') === 'database' && preg_match('/\A[a-f0-9]{64}\z/', $ticket) === 1, 404);
        $record = Cache::get(self::PREFIX.hash('sha256', $ticket));
        abort_unless(is_array($record) && (string) ($record['file'] ?? '') === $fileId
            && is_int($record['expires_at'] ?? null) && now()->timestamp < $record['expires_at'], 404);
        $scope = $record['scope'] ?? null;
        abort_unless(($scope === 'normal' && self::runtimeReady()) || $scope === 'dev-probe', 404);
        abort_unless(config('session.driver') === 'database'
            && DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('id', $record['session'])->where('user_id', $record['user'])
                ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
                ->exists(), 404);
        $user = User::find($record['user']);
        $file = GamesFile::findOrFail($record['file']);
        abort_unless($user !== null && Gate::forUser($user)->allows('play', $file), 403);
        if ($scope === 'dev-probe') {
            abort_unless(DevMvQaProbe::active($user,$file)
                && ($record['probe_until'] ?? null) === (int) config('player.mv_dev_qa_probe_until'),404);
        }
        abort_unless(is_string($record['archive'] ?? null) && hash_equals($record['archive'], hash('sha256', $file->filename ?? '')), 404);
        abort_unless(is_string($record['archive_snapshot'] ?? null)
            && app(ArchiveFixity::class)->snapshotMatches($file,$record['archive_snapshot']),404);
        $index = self::index($file);
        abort_unless(is_string($record['root'] ?? null)
            && hash_equals($record['root'],self::rootIdentity($index)),404);
        return [$file, $record['bridge'], $record, $index->value];
    }

    public function authorizeBridge(Request $request, string $fileId, ?string $closeTicket=null, ?string $closeBridge=null, bool $readOnly=false): int
    {
        [, $record] = $this->authenticatedLaunch($request,$fileId,$closeTicket,$closeBridge);
        abort_unless($record['scope'] === 'normal' || $readOnly,404);
        return $record['generation'];
    }

    /** Return the authorized root and archive identity for the post-read check. */
    public function authorizeResource(Request $request, string $fileId): array
    {
        [$file, $record, $root] = $this->authenticatedLaunch($request, $fileId);
        return [$file, $root, $record['archive_snapshot']];
    }

    private function authenticatedLaunch(Request $request, string $fileId, ?string $closeTicket=null, ?string $closeBridge=null): array
    {
        $ticket = $closeTicket ?? $request->header('X-MV-Ticket', '');
        $bridge = $closeBridge ?? $request->header('X-MV-Bridge', '');
        [$file, $expected, $record, $root] = $this->resolve($ticket, $fileId);
        abort_unless($request->user() !== null
            && (string) $request->user()->id === (string) $record['user']
            && hash_equals($record['session'], $request->session()->getId())
            && hash_equals($expected, $bridge), 403);
        abort_unless(is_int($record['generation'] ?? null),409);
        app(PlaytimeGeneration::class)->requireCurrent($request->user(),$record['generation']);
        return [$file, $record, $root];
    }
}
