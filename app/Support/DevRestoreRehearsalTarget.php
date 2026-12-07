<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A separately named, loopback-only disposable DEV clone, never the active
 * DEV database. This is a rehearsal boundary, not promotion authorization.
 */
final class DevRestoreRehearsalTarget
{
    private function __construct(
        private readonly string $database,
        private readonly string $server,
        private readonly string $source,
        private readonly string $revision,
    ) {}

    public static function open(string $database,string $server,string $source,string $revision): self
    {
        $target=new self($database,$server,$source,$revision);
        $target->connection();
        return $target;
    }

    /** Shared offline-only context. Does not connect to any database. */
    public static function assertOfflineContext(string $revision): void
    {
        $interfaces=function_exists('net_get_interfaces')?net_get_interfaces():false;
        $readOnlyCode=false;
        foreach (@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES)?:[] as $line) {
            $fields=explode(' ',$line);
            if (($fields[4]??null)===base_path() && in_array('ro',explode(',',$fields[5]??''),true)) $readOnlyCode=true;
        }
        if (!app()->runningInConsole() || app()->environment('testing')
            || InternalQaCommandEnvironment::refusal()!==null
            || getenv('RMARCHIV_PRIVACY_OFFLINE')!=='1'
            || config('app.url')!=='https://dev.rmarchiv.de' || config('app.debug')!==false
            || config('database.default')!=='mysql'
            || config('database.connections.mysql.host')!=='127.0.0.1'
            || config('session.driver')!=='array' || config('cache.default')!=='array'
            || config('mail.default')!=='array' || config('oidc.enabled')
            || config('playtime.community_public_enabled')!==false
            || config('playtime.community_aggregation_enabled')!==false
            || config('player.mv_runtime_enabled')!==false
            || !$readOnlyCode || !is_array($interfaces) || array_keys($interfaces)!==['lo']
            || !preg_match('/\A[a-f0-9]{40}\z/',$revision)
            || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev'
            || trim((string)@file_get_contents(base_path('.git/refs/heads/dev')))!==$revision) {
            throw new RuntimeException('Verified offline DEV context required.');
        }
    }

    /** Exact reserved identities, no ordinary accounts in a mutating rehearsal. */
    public static function syntheticIdentities(iterable $rows,string $database): array
    {
        if (!preg_match('/\Armarchiv_restore_([a-f0-9]{12})\z/',$database,$match)) {
            throw new RuntimeException('Invalid synthetic restore scope.');
        }
        $prefix='rmarchiv-restore-'.$match[1].'-';
        $roles=['catalog','erased','preserved','deleted'];
        $ids=[];
        foreach ($rows as $row) {
            $role=substr((string)$row->name,strlen($prefix));
            if (!in_array($role,$roles,true) || isset($ids[$role])
                || $row->name!==$prefix.$role || $row->email!==$prefix.$role.'@example.invalid'
                || (int)$row->id<1) {
                throw new RuntimeException('Non-fixture account in synthetic rehearsal. Keep quarantined.');
            }
            $ids[$role]=(int)$row->id;
        }
        if (!isset($ids['catalog'],$ids['erased'],$ids['preserved']) || !in_array(count($ids),[3,4],true)
            || count(array_unique($ids))!==count($ids)) {
            throw new RuntimeException('Incomplete synthetic rehearsal identities.');
        }
        ksort($ids);
        return $ids;
    }

    public function assertSyntheticAccounts(): array
    {
        $db=$this->connection();
        return self::syntheticIdentities($db->table('users')->select('id','name','email')->limit(5)->get(),$this->database);
    }

    public function connection(): Connection
    {
        self::assertOfflineContext($this->revision);
        $interfaces=function_exists('net_get_interfaces')?net_get_interfaces():false;
        $mounts=@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES);
        $readOnlyCode=false;
        foreach ($mounts?:[] as $line) {
            $fields=explode(' ',$line);
            if (($fields[4]??null)===base_path() && in_array('ro',explode(',',$fields[5]??''),true)) $readOnlyCode=true;
        }
        $db=DB::connection('mysql');
        if (!app()->runningInConsole() || app()->environment('testing')
            || InternalQaCommandEnvironment::refusal()!==null
            || config('app.url')!=='https://dev.rmarchiv.de'
            || config('app.debug')!==false
            || config('database.default')!=='mysql'
            || config('session.driver')!=='array' || config('cache.default')!=='array'
            || config('mail.default')!=='array' || config('oidc.enabled')
            || config('playtime.community_public_enabled')!==false
            || config('playtime.community_aggregation_enabled')!==false
            || config('player.mv_runtime_enabled')!==false
            || !$readOnlyCode || !is_array($interfaces) || array_keys($interfaces)!==['lo']
            || !preg_match('/\Armarchiv_restore_[a-f0-9]{12}\z/',$this->database)
            || $db->getDatabaseName()!==$this->database
            || $db->getConfig('username')!=='rmarchiv_restore'
            || $db->getConfig('host')!=='127.0.0.1'
            || !preg_match('/\A[a-f0-9]{64}\z/',$this->server)
            || !preg_match('/\A[a-f0-9]{64}\z/',$this->source)
            || hash_equals($this->server,$this->source)
            || !preg_match('/\A[a-f0-9]{40}\z/',$this->revision)
            || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev'
            || trim((string)@file_get_contents(base_path('.git/refs/heads/dev')))!==$this->revision) {
            throw new RuntimeException('DEV restore requires a separately named, verified loopback-only rehearsal clone.');
        }
        $row=$db->selectOne("SELECT DATABASE() AS db_name, LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256)) AS fingerprint, VERSION() AS version, CURRENT_USER() AS account");
        if ($row->db_name!==$this->database || !hash_equals($this->server,(string)$row->fingerprint)
            || !str_contains(strtolower((string)$row->version),'mariadb')
            || !str_starts_with((string)$row->account,'rmarchiv_restore@')) {
            throw new RuntimeException('DEV restore clone identity mismatch.');
        }
        return $db;
    }

    public static function privateDirectory(string $path): string
    {
        $stat=@lstat($path);
        if (!function_exists('posix_geteuid') || realpath($path)!==$path || !$stat
            || ($stat['mode'] & 0170000)!==0040000 || ($stat['mode'] & 0777)!==0700
            || $stat['uid']!==posix_geteuid()
            || $path===base_path() || str_starts_with($path,base_path().'/')) {
            throw new RuntimeException('Restore evidence requires a private canonical directory outside the repository.');
        }
        return $path;
    }
}
