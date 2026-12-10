<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DatabaseWriteProfile;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class ProfileDatabaseWrites extends Command
{
    protected $signature = 'performance:db-write-profile
        {--expected-address= : Independently confirmed DEV database IPv4}
        {--expected-hostname= : Independently confirmed DEV database hostname}';

    protected $description = 'Read fixed MariaDB durability and aggregate write counters on verified DEV';

    public function handle(DatabaseWriteProfile $profile): int
    {
        $stage = 'context';
        try {
            \Laravel\Nightwatch\Facades\Nightwatch::dontSample();
            \Debugbar::disable();
            $address = $this->option('expected-address');
            $hostname = $this->option('expected-hostname');
            if ($this->option('env') !== null || !app()->runningInConsole()
                || app()->environment('production', 'testing') || InternalQaCommandEnvironment::refusal() !== null
                || config('app.url') !== 'https://dev.rmarchiv.de' || config('app.debug') !== false
                || config('database.default') !== 'mysql'
                || trim((string) @file_get_contents(base_path('.git/HEAD'))) !== 'ref: refs/heads/dev'
                || !is_string($address) || !filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                || !is_string($hostname) || !preg_match('/\A[a-zA-Z0-9-]{1,63}\z/', $hostname)) {
                throw new RuntimeException();
            }
            $db = DB::connection('mysql');
            $host = $db->getConfig('host');
            if (!is_string($host) || gethostbyname($host) !== $address || $db->transactionLevel() !== 0) {
                throw new RuntimeException();
            }
            $db->disableQueryLog();
            $stage = 'database identity';
            $server = $db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version', [], false);
            if (!$server || $server->db_name !== $db->getDatabaseName() || $server->hostname !== $hostname
                || !str_contains(strtolower($server->version), 'mariadb')) {
                throw new RuntimeException();
            }
            $stage = 'aggregate metadata';
            $this->line(json_encode($profile->capture($db), JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Database write profile refused or failed at '.$stage.'.');
            return self::FAILURE;
        }
    }
}
