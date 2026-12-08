<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\DevRestoreRehearsalTarget;
use App\Support\JournalRestoreContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\Support\DatabaseJournalFixture;
use Throwable;

final class RehearseDatabaseJournalFixture extends Command
{
    protected $signature='privacy:db-journal-fixture
        {phase : prepare, erase or verify}
        {directory : Private synthetic fixture evidence directory}
        {--expected-database=}
        {--expected-server=}
        {--source-server=}
        {--expected-revision=}';

    protected $description='Exercise the same-database erasure journal in named synthetic DEV clones';

    public function handle(): int
    {
        $stage='context';
        try {
            if ($this->option('env')!==null) throw new RuntimeException('Unsupported context.');
            $phase=(string)$this->argument('phase');
            if (!in_array($phase,['prepare','erase','verify'],true)) throw new RuntimeException('Unsupported fixture phase.');
            $database=(string)$this->option('expected-database');
            $target=DevRestoreRehearsalTarget::open($database,(string)$this->option('expected-server'),
                (string)$this->option('source-server'),(string)$this->option('expected-revision'));
            $directory=DevRestoreRehearsalTarget::privateDirectory((string)$this->argument('directory'));
            $stage='schema';
            if ($phase==='prepare') {
                $db=$target->connection();
                if ((int)$db->selectOne('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=?',[$database])->n!==0
                    || !class_exists(DatabaseJournalFixture::class)
                    || Artisan::call('migrate',['--force'=>true])!==0) throw new RuntimeException('Expected empty synthetic schema.');
                $ids=DatabaseJournalFixture::createAccounts('rmarchiv-restore-'.substr($database,-12).'-');
            }
            $context=JournalRestoreContext::dev($target,'/restore-storage');
            $stage=$phase;
            $result=match($phase) {
                'prepare'=>DatabaseJournalFixture::prepare($context,$directory,$ids),
                'erase'=>DatabaseJournalFixture::erase($context,$directory),
                'verify'=>DatabaseJournalFixture::verify($context,$directory),
            };
            $this->line(json_encode(['phase'=>$phase]+$result,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Database journal fixture refused or failed at '.$stage.'. Keep quarantined.');
            return self::FAILURE;
        }
    }
}
