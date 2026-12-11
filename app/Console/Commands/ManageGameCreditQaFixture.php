<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** One exact, reversible synthetic credit-fallback fixture for the isolated QA clone. */
final class ManageGameCreditQaFixture extends Command
{
    protected $signature = 'qa:game-credit-fixture {operation : setup, verify, or cleanup}';
    protected $description = 'Manage the isolated synthetic game-credit fallback QA fixture';

    private const MARKER = 'RMARCHIV QA SYNTHETIC CREDIT FALLBACK 849';
    private const APP_CONTAINER_HOSTNAME = '887edd0bf863';
    private const DB_CONTAINER_HOSTNAME = '45ff1ebff163';

    private function guard(): void
    {
        if (!app()->runningInConsole() || !app()->environment('testing')
            || config('database.default') !== 'mysql'
            || config('database.connections.mysql.host') !== 'rmarchiv-test-db'
            || DB::connection('mysql')->getDatabaseName() !== 'rmarchiv_test'
            || gethostname() !== self::APP_CONTAINER_HOSTNAME
            || getenv('RMARCHIV_QA_CLONE') !== '1'
            || trim((string) @file_get_contents(base_path('.git/HEAD'))) !== 'ref: refs/heads/dev') {
            throw new RuntimeException('Fixture is restricted to the designated isolated QA clone.');
        }
        $server = DB::connection('mysql')->selectOne(
            'SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version'
        );
        if ($server->db_name !== 'rmarchiv_test' || $server->hostname !== self::DB_CONTAINER_HOSTNAME
            || !str_contains(strtolower($server->version), 'mariadb')) {
            throw new RuntimeException('QA clone database identity mismatch.');
        }
    }

    private function receiptPath(): string
    {
        $directory = storage_path('app/private/qa-game-credit-fixture');
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Private receipt directory unavailable.');
        }
        if (is_link($directory) || realpath($directory) !== $directory) {
            throw new RuntimeException('Private receipt directory is unsafe.');
        }
        @chmod($directory, 0700);
        return $directory . '/current.json';
    }

    private function readReceipt(): array
    {
        $path = $this->receiptPath();
        $stat = @lstat($path);
        if (!is_array($stat) || is_link($path) || ($stat['mode'] & 0170000) !== 0100000
            || ($stat['mode'] & 0777) !== 0600 || $stat['nlink'] !== 1 || $stat['size'] > 16384
            || realpath($path) !== $path) {
            throw new RuntimeException('Fixture receipt missing or unsafe.');
        }
        $contents = (string) file_get_contents($path);
        if (str_ends_with($contents, '\\n')) $contents = substr($contents, 0, -2);
        $receipt = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        if (($receipt['marker'] ?? null) !== self::MARKER
            || !is_int($receipt['game_id'] ?? null) || !is_int($receipt['maker_id'] ?? null)
            || !is_int($receipt['language_id'] ?? null) || !is_int($receipt['license_id'] ?? null)
            || !is_array($receipt['credit_ids'] ?? null) || count($receipt['credit_ids']) !== 2
            || count(array_unique($receipt['credit_ids'])) !== 2) {
            throw new RuntimeException('Fixture receipt content invalid.');
        }
        return $receipt;
    }

    private function writeReceipt(array $receipt): void
    {
        $path = $this->receiptPath();
        if (file_exists($path) || is_link($path)) {
            throw new RuntimeException('Fixture receipt already exists.');
        }
        $old = umask(0077);
        try {
            $handle = @fopen($path, 'xb');
            if (!is_resource($handle)) throw new RuntimeException('Cannot create private fixture receipt.');
            try {
                $json = json_encode($receipt, JSON_THROW_ON_ERROR) . "\n";
                if (fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
                    throw new RuntimeException('Fixture receipt write incomplete.');
                }
            } finally {
                fclose($handle);
            }
        } finally {
            umask($old);
        }
        @chmod($path, 0600);
        $stat = @lstat($path);
        if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000
            || ($stat['mode'] & 0777) !== 0600 || $stat['nlink'] !== 1) {
            @unlink($path);
            throw new RuntimeException('Fixture receipt permissions mismatch.');
        }
    }

    private function setup(): array
    {
        $path = storage_path('app/private/qa-game-credit-fixture/current.json');
        if (file_exists($path) || is_link($path) || is_dir(dirname($path))
            || DB::table('games')->where('title', 'like', self::MARKER . '%')->exists()) {
            throw new RuntimeException('A prior fixture already exists.');
        }
        $owner = DB::table('users')->where('name', 'RMArchiv-QA')->first();
        if (!$owner || DB::table('users')->where('name', 'RMArchiv-QA')->count() !== 1) {
            throw new RuntimeException('Unique QA fixture owner unavailable.');
        }
        $now = now();
        $ids = [];
        try {
            DB::transaction(function () use ($owner, $now, &$ids): void {
                $ids['maker_id'] = DB::table('makers')->insertGetId([
                    'title' => self::MARKER, 'short' => 'qa849', 'website_url' => '',
                    'user_id' => $owner->id, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $ids['language_id'] = DB::table('languages')->insertGetId([
                    'name' => 'Synthetic QA English', 'short' => 'qa849',
                ]);
                $ids['license_id'] = DB::table('licenses')->insertGetId([
                    'title' => self::MARKER, 'icon' => '',
                ]);
                $ids['game_id'] = DB::table('games')->insertGetId([
                    'title' => self::MARKER . ' Incomplete credits',
                    'subtitle' => '', 'desc_md' => 'Synthetic QA fixture only.',
                    'desc_html' => '<p>Synthetic QA fixture only.</p>', 'website_url' => '',
                    'user_id' => $owner->id, 'views' => 0, 'release_date' => '2000-01-01',
                    'maker_id' => $ids['maker_id'], 'lang_id' => $ids['language_id'],
                    'license_id' => $ids['license_id'], 'is_banned' => 0, 'is_banned_reason' => '',
                    'is_banned_at' => '2000-01-01 00:00:00', 'invisible_on_start_page' => 0,
                    'client_visible' => 1, 'nsfw' => 0, 'comments' => 0,
                    'voteup' => 0, 'votedown' => 0, 'avg' => '0',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $ids['credit_ids'][] = DB::table('user_credits')->insertGetId([
                    'game_id' => $ids['game_id'], 'user_id' => 2147483000,
                    'credit_type_id' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $ids['credit_ids'][] = DB::table('user_credits')->insertGetId([
                    'game_id' => $ids['game_id'], 'user_id' => $owner->id,
                    'credit_type_id' => 2147483000, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }, 3);
            $receipt = ['marker' => self::MARKER] + $ids;
            $this->writeReceipt($receipt);
            return ['game_id' => $ids['game_id'], 'credit_rows' => count($ids['credit_ids'])];
        } catch (Throwable $error) {
            if (isset($ids['game_id'])) DB::table('user_credits')->where('game_id', $ids['game_id'])->delete();
            if (isset($ids['game_id'])) DB::table('games')->where('id', $ids['game_id'])->where('title', self::MARKER . ' Incomplete credits')->delete();
            if (isset($ids['maker_id'])) DB::table('makers')->where('id', $ids['maker_id'])->where('title', self::MARKER)->delete();
            if (isset($ids['language_id'])) DB::table('languages')->where('id', $ids['language_id'])->where('short', 'qa849')->delete();
            if (isset($ids['license_id'])) DB::table('licenses')->where('id', $ids['license_id'])->where('title', self::MARKER)->delete();
            throw $error;
        }
    }

    private function verify(): array
    {
        $receipt = $this->readReceipt();
        $game = DB::table('games')->where('id', $receipt['game_id'])
            ->where('title', self::MARKER . ' Incomplete credits')->first();
        if (!$game || (int) $game->maker_id !== $receipt['maker_id']
            || (int) $game->lang_id !== $receipt['language_id']
            || (int) $game->license_id !== $receipt['license_id']) {
            throw new RuntimeException('Synthetic game identity mismatch.');
        }
        $credits = DB::table('user_credits')->whereIn('id', $receipt['credit_ids'])
            ->where('game_id', $receipt['game_id'])->orderBy('id')->get();
        if ($credits->count() !== 2
            || (int) $credits[0]->user_id !== 2147483000
            || (int) $credits[1]->credit_type_id !== 2147483000
            || DB::table('users')->where('id', 2147483000)->exists()
            || DB::table('user_credit_types')->where('id', 2147483000)->exists()) {
            throw new RuntimeException('Incomplete credit relations do not match the fixture.');
        }
        return ['game_id' => $receipt['game_id'], 'credit_rows' => 2, 'orphan_user' => true, 'missing_type' => true];
    }

    private function verifyClean(): array
    {
        $path = storage_path('app/private/qa-game-credit-fixture/current.json');
        if (file_exists($path) || is_link($path) || is_dir(dirname($path))
            || DB::table('games')->where('title', 'like', self::MARKER . '%')->exists()
            || DB::table('makers')->where('title', self::MARKER)->exists()
            || DB::table('languages')->where('short', 'qa849')->exists()
            || DB::table('licenses')->where('title', self::MARKER)->exists()
            || DB::table('user_credits')->where('user_id', 2147483000)->exists()
            || DB::table('user_credits')->where('credit_type_id', 2147483000)->exists()) {
            throw new RuntimeException('Fixture residue remains after cleanup.');
        }
        return ['fixture_rows' => 0, 'receipt_present' => false];
    }

    private function cleanup(): array
    {
        $receipt = $this->readReceipt();
        $this->verify();
        DB::transaction(function () use ($receipt): void {
            DB::table('user_credits')->where('game_id', $receipt['game_id'])
                ->whereIn('id', $receipt['credit_ids'])->delete();
            DB::table('games')->where('id', $receipt['game_id'])
                ->where('title', self::MARKER . ' Incomplete credits')->delete();
            DB::table('makers')->where('id', $receipt['maker_id'])->where('title', self::MARKER)->delete();
            DB::table('languages')->where('id', $receipt['language_id'])->where('short', 'qa849')->delete();
            DB::table('licenses')->where('id', $receipt['license_id'])->where('title', self::MARKER)->delete();
        }, 3);
        foreach ([
            ['user_credits', 'id', $receipt['credit_ids']],
            ['games', 'id', [$receipt['game_id']]],
            ['makers', 'id', [$receipt['maker_id']]],
            ['languages', 'id', [$receipt['language_id']]],
            ['licenses', 'id', [$receipt['license_id']]],
        ] as [$table, $column, $ids]) {
            if (DB::table($table)->whereIn($column, $ids)->exists()) {
                throw new RuntimeException('Fixture rows remain after cleanup.');
            }
        }
        $path = $this->receiptPath();
        if (!@unlink($path) || !@rmdir(dirname($path))) {
            throw new RuntimeException('Fixture receipt cleanup failed.');
        }
        return ['rows_removed' => 6, 'receipt_removed' => true, 'receipt_directory_removed' => true];
    }

    public function handle(): int
    {
        try {
            $this->guard();
            $result = match ($this->argument('operation')) {
                'setup' => $this->setup(),
                'verify' => $this->verify(),
                'cleanup' => $this->cleanup(),
                'verify-clean' => $this->verifyClean(),
                default => throw new RuntimeException('Unknown fixture operation.'),
            };
            $this->line(json_encode(['status' => 'ok'] + $result, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('QA game-credit fixture refused or failed; no details or paths emitted.');
            return self::FAILURE;
        }
    }
}
