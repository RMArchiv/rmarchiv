<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DatabaseErasureJournal;
use App\Services\DatabaseJournalSnapshot;
use App\Services\PrivacyDatabaseInventory;
use App\Support\DevRestoreRehearsalTarget;
use App\Support\InternalQaCommandEnvironment;
use App\Support\JournalRestoreContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Export the current journal before replacing any database. Reapply only in a
 * verified, quarantined synthetic DEV clone. This is not a promotion command.
 */
final class ReconcileDatabaseJournal extends Command
{
    protected $signature='privacy:db-journal
        {phase : capture or reapply}
        {directory : Private separate journal snapshot directory}
        {--expected-database= : Independently identified database}
        {--expected-server= : Independently identified DB fingerprint}
        {--source-server= : Distinct active DEV fingerprint for named clone}
        {--expected-revision= : Exact dev commit}
        {--live-dev-source : Read-only current active DEV journal capture only}
        {--expected-address= : Exact active DEV DB address for capture}
        {--expected-hostname= : Exact active DEV DB hostname for capture}
        {--expected-sequence= : Separately retained latest journal sequence}
        {--expected-head= : Separately retained latest journal head}
        {--expected-sha256= : Separately retained encrypted snapshot digest}
        {--expected-table-list= : Independent older backup table-list pin}
        {--expected-inventory= : Independent older backup full inventory pin}
        {--writers-fenced : Operator confirms all source, restore and evidence writers are fenced}';

    protected $description='Retain current same-DB tombstones and reapply them to a quarantined older DEV restore';

    private function liveSource(): void
    {
        $revision=(string)$this->option('expected-revision');
        $address=$this->option('expected-address');
        $hostname=$this->option('expected-hostname');
        $host=config('database.connections.mysql.host');
        $pin=$this->option('expected-server');
        if (!app()->runningInConsole() || app()->environment('testing')
            || InternalQaCommandEnvironment::refusal()!==null || config('app.url')!=='https://dev.rmarchiv.de'
            || config('app.debug')!==false || config('database.default')!=='mysql'
            || $this->option('expected-database')!=='rmarchiv_root' || $this->option('source-server')!==null
            || !is_string($address)||filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)===false
            || !is_string($hostname)||!preg_match('/\A[a-zA-Z0-9-]{1,63}\z/',$hostname)
            || !is_string($host)||gethostbyname($host)!==$address
            || !is_string($pin)||!preg_match('/\A[a-f0-9]{64}\z/',$pin)
            || !preg_match('/\A[a-f0-9]{40}\z/',$revision)
            || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev'
            || trim((string)@file_get_contents(base_path('.git/refs/heads/dev')))!==$revision) {
            throw new RuntimeException('Unverified active DEV journal source.');
        }
        $db=DB::connection('mysql');
        $row=$db->selectOne("SELECT DATABASE() AS db_name, @@hostname AS hostname, LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256)) AS fingerprint, VERSION() AS version");
        if ($db->transactionLevel()!==0||$row->db_name!=='rmarchiv_root'||$row->hostname!==$hostname
            ||!hash_equals($pin,(string)$row->fingerprint)||!str_contains(strtolower((string)$row->version),'mariadb')) {
            throw new RuntimeException('Unverified active DEV journal source.');
        }
    }

    public function handle(DatabaseJournalSnapshot $snapshot,DatabaseErasureJournal $journal,PrivacyDatabaseInventory $inventory): int
    {
        $stage='context';
        try {
            if ($this->option('env')!==null||!$this->option('writers-fenced')) throw new RuntimeException('Writer fence required.');
            $phase=(string)$this->argument('phase');
            if (!in_array($phase,['capture','reapply'],true)) throw new RuntimeException('Invalid journal phase.');
            $target=null;
            if ($this->option('live-dev-source')) {
                if ($phase!=='capture') throw new RuntimeException('Active source is capture-only.');
                $this->liveSource();
            } else {
                if ($this->option('expected-address')!==null||$this->option('expected-hostname')!==null) {
                    throw new RuntimeException('Unexpected active source parameters.');
                }
                $target=DevRestoreRehearsalTarget::open((string)$this->option('expected-database'),
                    (string)$this->option('expected-server'),(string)$this->option('source-server'),
                    (string)$this->option('expected-revision'));
                $target->assertSyntheticAccounts();
            }
            $dir=(string)$this->argument('directory');
            if ($phase==='capture') {
                foreach (['expected-sequence','expected-head','expected-sha256','expected-table-list','expected-inventory'] as $name) {
                    if ($this->option($name)!==null) throw new RuntimeException('Unexpected restore pin.');
                }
                $stage='capture';
                $receipt=$snapshot->capture($dir);
            } else {
                $stage='current evidence';
                $sequence=$this->option('expected-sequence');
                if (!is_string($sequence)||!ctype_digit($sequence)||(string)(int)$sequence!==$sequence||(int)$sequence<1) {
                    throw new RuntimeException('Independent sequence required.');
                }
                $head=(string)$this->option('expected-head');
                $rows=$snapshot->read($dir,(string)$this->option('expected-sha256'),(int)$sequence,$head,true);
                $stage='older database inventory';
                $db=$target->connection();
                $db->statement('SET TRANSACTION READ ONLY');
                $db->transaction(fn()=>$inventory->verify($db,(string)$this->option('expected-table-list'),
                    (string)$this->option('expected-inventory')));
                $stage='reapply';
                $receipt=$journal->reapply(JournalRestoreContext::dev($target,'/restore-storage'),$rows,(int)$sequence,$head);
                $receipt['head']=['sequence'=>(int)$sequence,'digest'=>$head];
            }
            $this->line(json_encode(['phase'=>$phase]+$receipt,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Database journal refused or failed at '.$stage.'. Keep the restore quarantined.');
            return self::FAILURE;
        }
    }
}
