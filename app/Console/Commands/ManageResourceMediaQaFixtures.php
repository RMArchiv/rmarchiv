<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ResourceMediaQaFixtures;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Guarded create and exact cleanup of three synthetic preview fixtures on DEV. */
final class ManageResourceMediaQaFixtures extends Command
{
    protected $signature='qa:resource-media-fixtures
        {--create : Create the three synthetic preview fixtures}
        {--cleanup : Remove only the exact fixtures in the private receipt}
        {--backup-id= : Fresh verified DEV backup receipt required for creation}
        {--expected-address= : Independently confirmed DEV database IPv4}
        {--expected-hostname= : Independently confirmed DEV database hostname}';
    protected $description='Create or clean up exact synthetic resource preview fixtures on DEV';

    private function identity(): array
    {
        if ($this->option('env')!==null || (!app()->environment('dev','development','local'))
            || config('app.url')!=='https://dev.rmarchiv.de' || config('app.debug')!==false
            || config('database.default')!=='mysql' || !app()->runningInConsole()
            || trim((string)@file_get_contents(base_path('.git/HEAD')))!=='ref: refs/heads/dev') {
            throw new RuntimeException('Unsupported QA fixture environment.');
        }
        $db=DB::connection('mysql');
        $host=$db->getConfig('host');
        $address=$this->option('expected-address');
        $hostname=$this->option('expected-hostname');
        if ($db->getDatabaseName()!=='rmarchiv_root' || $db->transactionLevel()!==0
            || !is_string($host) || !is_string($address) || !filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
            || gethostbyname($host)!==$address || !is_string($hostname)
            || !preg_match('/\A[a-zA-Z0-9-]{1,63}\z/',$hostname)) {
            throw new RuntimeException('DEV database identity not confirmed.');
        }
        $server=$db->selectOne('SELECT DATABASE() AS db_name, @@hostname AS hostname, VERSION() AS version');
        if ($server->db_name!=='rmarchiv_root' || $server->hostname!==$hostname
            || !str_contains(strtolower($server->version),'mariadb')) {
            throw new RuntimeException('DEV database server identity mismatch.');
        }
        return [$db,$address,$hostname];
    }

    private function verifyBackup(string $id,string $address,string $hostname): void
    {
        if (!preg_match('/\Abackup-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\z/',$id)) {
            throw new RuntimeException('Backup receipt ID invalid.');
        }
        $status=Artisan::call('db:backup',[
            '--verify'=>$id,'--expected-address'=>$address,'--expected-hostname'=>$hostname,
        ]);
        $receipt=json_decode(trim(Artisan::output()),true,32,JSON_THROW_ON_ERROR);
        $created=strtotime((string)($receipt['created_at']??''));
        if ($status!==0 || !is_array($receipt) || ($receipt['verified']??false)!==true
            || ($receipt['historical_media_policy_verified']??false)!==true
            || ($receipt['database']??null)!=='rmarchiv_root'
            || ($receipt['consistency']??null)!=='single-transaction-innodb'
            || !is_int($created) || time()-$created>3600 || $created>time()+300) {
            throw new RuntimeException('Fresh verified DEV backup required.');
        }
    }

    public function handle(ResourceMediaQaFixtures $fixtures): int
    {
        try {
            $create=(bool)$this->option('create');
            $cleanup=(bool)$this->option('cleanup');
            if ($create===$cleanup) throw new RuntimeException('Select exactly one fixture operation.');
            [, $address,$hostname]=$this->identity();
            if ($create) {
                $id=$this->option('backup-id');
                if (!is_string($id) || $id==='') throw new RuntimeException('Backup receipt required.');
                $this->verifyBackup($id,$address,$hostname);
                $owner=User::query()->where('name','RMArchiv-QA')->first();
                if (!$owner || $owner->isBanned() || User::query()->where('name','RMArchiv-QA')->count()!==1) {
                    throw new RuntimeException('QA fixture owner unavailable.');
                }
                $result=$fixtures->create($owner,$id);
                $this->line(json_encode(['status'=>'created']+$result,JSON_THROW_ON_ERROR));
            } else {
                $result=$fixtures->cleanup();
                $this->line(json_encode(['status'=>'cleaned']+$result,JSON_THROW_ON_ERROR));
            }
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('QA resource media fixture refused or failed. No details or paths emitted.');
            return self::FAILURE;
        }
    }
}
