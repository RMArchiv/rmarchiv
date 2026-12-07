<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PrivacyDatabaseInventory;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Read-only inspection of a cold-snapshot-derived database or an independent
 * logical restore. This never grants access to the normal DEV DB, runs a
 * backup producer, changes user data or grants promotion authority.
 */
final class PrivacyOfflineInventory extends Command
{
    protected $signature = 'privacy:offline-inventory
        {--expected-server= : Independently identified offline database fingerprint}
        {--source-server= : Independently identified distinct source fingerprint}
        {--expected-revision= : Exact checked out DEV revision}
        {--expected-table-list= : SHA-256 of independently verified privileged table names}
        {--expected-inventory= : Snapshot inventory pin required for logical restore}
        {--writers-fenced : Operator confirms exclusive, quiescent rehearsal}';

    protected $description = 'Read only a network-isolated DEV snapshot or compare its logical restore';

    public function handle(PrivacyDatabaseInventory $inventory): int
    {
        $stage = 'context';
        try {
            $server = (string) $this->option('expected-server');
            $source = (string) $this->option('source-server');
            $revision = (string) $this->option('expected-revision');
            $expected = $this->option('expected-inventory');
            $interfaces = function_exists('net_get_interfaces') ? net_get_interfaces() : false;
            $readOnlyCode = false;
            foreach (@file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $fields = explode(' ', $line);
                if (($fields[4] ?? null) === base_path() && in_array('ro', explode(',', $fields[5] ?? ''), true)) {
                    $readOnlyCode = true;
                }
            }
            if ($this->option('env') !== null || !$this->option('writers-fenced')
                || !app()->runningInConsole() || app()->environment('testing')
                || InternalQaCommandEnvironment::refusal() !== null
                || config('app.url') !== 'https://dev.rmarchiv.de' || config('app.debug') !== false
                || config('session.driver') !== 'array' || config('cache.default') !== 'array'
                || config('mail.default') !== 'array' || config('oidc.enabled')
                || config('player.mv_runtime_enabled') !== false
                || config('playtime.community_public_enabled') !== false
                || config('playtime.community_aggregation_enabled') !== false
                || !$readOnlyCode || !is_array($interfaces) || array_keys($interfaces) !== ['lo']
                || !self::sha($server) || !self::sha($source) || hash_equals($server, $source)
                || !self::sha($this->option('expected-table-list'))
                || ($expected !== null && !self::sha($expected))
                || !preg_match('/\A[a-f0-9]{40}\z/', $revision)
                || trim((string) @file_get_contents(base_path('.git/HEAD'))) !== 'ref: refs/heads/dev'
                || trim((string) @file_get_contents(base_path('.git/refs/heads/dev'))) !== $revision) {
                throw new RuntimeException('An independently verified, fenced, loopback-only offline DEV context is required.');
            }

            // A private read-only mount supplies existing offline DB credentials.
            // Never use the active application's connection, config or password.
            $stage = 'private client';
            $path = '/run/privacy-client.cnf';
            $stat = @lstat($path);
            if (!$stat || ($stat['mode'] & 0170000) !== 0100000
                || ($stat['mode'] & 0777) !== 0600 || $stat['nlink'] !== 1
                || $stat['uid'] !== posix_geteuid() || $stat['size'] < 1 || $stat['size'] > 4096) {
                throw new RuntimeException('Private offline client file required.');
            }
            $readOnlyCredential = false;
            foreach (@file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $fields = explode(' ', $line);
                if (($fields[4] ?? null) === $path && in_array('ro', explode(',', $fields[5] ?? ''), true)) {
                    $readOnlyCredential = true;
                }
            }
            if (!$readOnlyCredential) {
                throw new RuntimeException('Offline client file must be mounted read-only.');
            }
            $client = @parse_ini_file($path, true, INI_SCANNER_RAW)['client'] ?? null;
            if (!is_array($client) || ($client['user'] ?? null) !== 'root'
                || !is_string($client['password'] ?? null) || $client['password'] === '') {
                throw new RuntimeException('Invalid private offline client file.');
            }
            // The identical schema name is used only for the two offline copies
            // of the physical DEV snapshot. The mutating rehearsal retains its
            // stricter dedicated database/user guard and is not exposed here.
            config(['database.connections.privacy_offline' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306,
                'database' => 'rmarchiv_root', 'username' => 'root',
                'password' => $client['password'], 'charset' => 'utf8',
                'collation' => 'utf8_unicode_ci', 'prefix' => '', 'strict' => false,
                'engine' => null,
            ]]);
            unset($client);
            $stage = 'database identity';
            $db = DB::connection('privacy_offline');
            $row = $db->selectOne("SELECT DATABASE() AS db_name, CURRENT_USER() AS account, @@hostname AS hostname, LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256)) AS fingerprint, VERSION() AS version");
            $kind = $expected === null ? 'snapshot' : 'restore';
            if ($row->db_name !== 'rmarchiv_root' || !str_starts_with((string) $row->account, 'root@')
                || !preg_match('/\Aprivacy-'.$kind.'-[a-z0-9-]{1,40}\z/', (string) $row->hostname)
                || !hash_equals($server, (string) $row->fingerprint)
                || !str_contains(strtolower((string) $row->version), 'mariadb')
                || $db->transactionLevel() !== 0) {
                throw new RuntimeException('Offline database identity mismatch.');
            }
            $stage = 'table inventory';
            $db->statement('SET TRANSACTION READ ONLY');
            $receipt = $db->transaction(fn () => $expected === null
                ? $inventory->capture($db, (string) $this->option('expected-table-list'))
                : $inventory->verify($db, (string) $this->option('expected-table-list'), $expected));
            $this->line(json_encode(['kind' => $kind, 'server_fingerprint' => $server] + $receipt, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Offline database inventory refused or failed at '.$stage.'. Keep the copy quarantined.');
            return self::FAILURE;
        } finally {
            DB::purge('privacy_offline');
            config(['database.connections.privacy_offline' => null]);
        }
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }
}
