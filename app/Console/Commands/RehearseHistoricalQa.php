<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\HistoricalQaInventory;
use App\Services\HistoricalQaBackupInventory;
use App\Services\InternalQaClassification;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use DomainException;
use Throwable;

final class RehearseHistoricalQa extends Command
{
    protected $signature = 'qa:historical-fixtures {owner : Verified synthetic fixture owner ID} {--expect= : Digest from the unchanged preview} {--force : Apply only in isolated CI} {--backup-inventory : Read-only full application inventory while operator has quiesced all writers} {--expected-database= : Independently verified database name for backup inventory} {--expected-server= : Independently verified server fingerprint for backup inventory}';
    protected $description = 'Validate the exact historical QA inventory and rehearse its audited transfer in CI';

    public function handle(InternalQaClassification $classification, HistoricalQaInventory $inventory, HistoricalQaBackupInventory $backup): int
    {
        if ($this->option('env') !== null || InternalQaCommandEnvironment::refusal() !== null) {
            $this->error('Unsupported QA environment.');
            return self::FAILURE;
        }
        $testing=app()->environment('testing') && getenv('RMARCHIV_TEST_ISOLATED')==='1'
            && config('database.default')==='mysql'
            && config('database.connections.mysql.database')==='rmarchiv_test'
            && config('database.connections.mysql.username')==='rmarchiv_test'
            && in_array(config('database.connections.mysql.host'),['127.0.0.1','rmarchiv-test-db'],true);
        $dev=!app()->environment('testing') && parse_url((string)config('app.url'),PHP_URL_HOST)==='dev.rmarchiv.de';
        $apply=(bool)$this->option('force');
        $backupMode=(bool)$this->option('backup-inventory');
        $expectedDatabase=$this->option('expected-database');
        $expectedServer=$this->option('expected-server');
        if (($backupMode && ($apply || $this->option('expect')!==null
                || !is_string($expectedDatabase) || !preg_match('/\A[a-zA-Z0-9_]{1,64}\z/',$expectedDatabase)
                || !is_string($expectedServer) || !preg_match('/\A[a-f0-9]{64}\z/',$expectedServer)))
            || (!$backupMode && ($expectedDatabase!==null || $expectedServer!==null))) {
            $this->error('Backup inventory is a dedicated read-only operation requiring independently verified target identity.');
            return self::INVALID;
        }
        if ((!$testing && !$dev) || ($apply && !$testing)) {
            $this->error('Transfer writes are permitted only against the isolated test database.');
            return self::FAILURE;
        }
        $owner=(string)$this->argument('owner');
        if (!ctype_digit($owner) || (int)$owner<1 || (string)(int)$owner!==$owner) return self::INVALID;
        $expected=$this->option('expect');
        if ($apply && (!is_string($expected) || !preg_match('/\A[a-f0-9]{64}\z/',$expected))) {
            $this->error('An exact fresh preview digest is required for isolated apply.');
            return self::INVALID;
        }
        try {
            if ($backupMode && DB::transactionLevel()!==0) throw new DomainException('Backup inventory cannot use a nested transaction.');
            // DEV never acquires row locks or writes. A nested test transaction
            // already isolates its read-only preview; no SQL access-mode override there.
            if (!$apply && DB::transactionLevel()===0) DB::statement('SET TRANSACTION READ ONLY');
            $result=DB::transaction(function () use ($owner,$apply,$expected,$classification,$inventory,$backupMode,$backup,$expectedDatabase,$expectedServer) {
                $server=$backupMode?$backup->identify($expectedDatabase,$expectedServer):null;
                $preview=$inventory->inspect((int)$owner,$apply);
                if ($backupMode) return $backup->capture((int)$owner,$preview,$server);
                if (!$apply) return $preview;
                if (!hash_equals($expected,$preview['digest'])) throw new DomainException('Historical inventory changed after preview.');
                foreach (array_keys(HistoricalQaInventory::GAMES) as $id) {
                    $classification->change($id,true,HistoricalQaInventory::REHEARSAL_REASON);
                }
                foreach (array_keys(HistoricalQaInventory::DEVELOPERS) as $id) {
                    $changed=DB::table('developer')->where('id',$id)->where('internal_qa',0)->update(['internal_qa'=>1]);
                    if ($changed===1) DB::table('internal_qa_developer_audit')->insert([
                        'developer_id'=>$id,'old_value'=>0,'new_value'=>1,'reason'=>HistoricalQaInventory::REHEARSAL_REASON,'created_at'=>now()]);
                }
                $after=$inventory->inspect((int)$owner,true);
                if ($after['changes']!==['games'=>0,'developers'=>0]
                    || !hash_equals($preview['preserved_digest'],$after['preserved_digest'])) {
                    throw new DomainException('Historical transfer did not preserve the inventoried data.');
                }
                return $preview+['after_digest'=>$after['digest']];
            },$apply?3:1);
            $this->line(json_encode($backupMode?$result:['mode'=>$apply?'isolated-apply':'dry-run']+$result,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (DomainException $error) {
            $this->error($error->getMessage());
        } catch (Throwable $error) {
            $this->error('Historical QA inventory operation failed closed. No transfer committed.');
        }
        return self::FAILURE;
    }
}
