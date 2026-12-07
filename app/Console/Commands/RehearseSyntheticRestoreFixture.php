<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CommunityPlaytimeConsent;
use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use App\Support\DevRestoreRehearsalTarget;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\Support\ArchiveFixtures;
use Throwable;

/**
 * Disposable named DEV clone only. Uses the same synthetic fixtures and
 * application services as the isolated CI restore, never a live account.
 */
final class RehearseSyntheticRestoreFixture extends Command
{
    protected $signature='privacy:restore-fixture
        {phase : provision, prepare, erase or verify}
        {directory : Private fixture evidence directory}
        {--expected-database= : Named synthetic DEV database}
        {--expected-server= : Independently identified clone fingerprint}
        {--source-server= : Independently identified original DEV fingerprint}
        {--expected-revision= : Exact tested dev revision}';

    protected $description='Prepare or verify synthetic-only named DEV clone restore evidence';

    private function require(bool $valid): void
    {
        if (!$valid) throw new RuntimeException('Unexpected synthetic fixture state.');
    }

    private function write(string $path,string $content): void
    {
        $old=umask(0077);
        try {$fp=fopen($path,'xb');} finally {umask($old);}
        $this->require(is_resource($fp));
        try {$this->require(fwrite($fp,$content)===strlen($content)&&fflush($fp)&&fsync($fp));}
        finally {fclose($fp);}
    }

    private function manifest(string $path): array
    {
        $s=@lstat($path);
        $this->require($s!==false&&($s['mode']&0170000)===0100000
            &&($s['mode']&0777)===0600&&$s['uid']===posix_geteuid()&&$s['nlink']===1
            &&$s['size']>0&&$s['size']<16384);
        return json_decode((string)file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    }

    private function digest(mixed $value): string
    {
        return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));
    }

    private function unchangedTables(Connection $db): string
    {
        $excluded=['play_sessions','play_session_credits','user_manual_playtimes','playtime_generations','playtime_community_consents'];
        $names=$db->select('SELECT TABLE_NAME AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY BINARY TABLE_NAME',[$db->getDatabaseName()]);
        $state=[];
        foreach ($names as $row) {
            $name=$row->n;
            $this->require(is_string($name)&&preg_match('/\A[a-zA-Z0-9_]+\z/',$name)===1);
            if (in_array($name,$excluded,true)) continue;
            $schema=(array)$db->selectOne('SHOW CREATE TABLE `'.$name.'`');
            $checksum=(array)$db->selectOne('CHECKSUM TABLE `'.$name.'` EXTENDED');
            $this->require(is_string($schema['Create Table']??null)&&isset($checksum['Checksum']));
            $state[$name]=[$this->digest($schema),(string)$checksum['Checksum'],$db->table($name)->count()];
        }
        return $this->digest($state);
    }

    private function preserved(Connection $db,int $id): string
    {
        $session=(array)$db->table('play_sessions')->where('user_id',$id)->sole();
        $credit=(array)$db->table('play_session_credits')->where('session_id',$session['id'])->sole();
        $manual=(array)$db->table('user_manual_playtimes')->where('user_id',$id)->sole();
        // State and update time are intentionally changed by restore fencing.
        unset($session['state'],$session['updated_at']);
        return $this->digest([$session,$credit,$manual]);
    }

    private function provision(string $directory,string $database): void
    {
        $this->require(preg_match('/\Armarchiv_restore_[a-f0-9]{12}\z/',$database)===1);
        foreach (['db.env','app.env','client.cnf'] as $name) {
            $this->require(!file_exists($directory.'/'.$name)&&!is_link($directory.'/'.$name));
        }
        $password=bin2hex(random_bytes(32));
        $root=bin2hex(random_bytes(32));
        $key='base64:'.base64_encode(random_bytes(32));
        $this->write($directory.'/db.env',"MARIADB_DATABASE=$database\nMARIADB_USER=rmarchiv_restore\nMARIADB_PASSWORD=$password\nMARIADB_ROOT_PASSWORD=$root\n");
        $this->write($directory.'/app.env',"DB_DATABASE=$database\nDB_USERNAME=rmarchiv_restore\nDB_PASSWORD=$password\nAPP_KEY=$key\n");
        $this->write($directory.'/client.cnf',"[client]\nuser=rmarchiv_restore\npassword=$password\n");
    }

    public function handle(): int
    {
        $stage='context';
        try {
            $this->require($this->option('env')===null);
            $phase=(string)$this->argument('phase');
            $revision=(string)$this->option('expected-revision');
            $database=(string)$this->option('expected-database');
            DevRestoreRehearsalTarget::assertOfflineContext($revision);
            $directory=DevRestoreRehearsalTarget::privateDirectory((string)$this->argument('directory'));
            $path=$directory.'/fixture.json';
            if ($phase==='provision') {
                $stage='private provisioning';
                $this->require($this->option('expected-server')===null&&$this->option('source-server')===null);
                $this->provision($directory,$database);
                $this->line('Private synthetic clone configuration created.');
                return self::SUCCESS;
            }
            $target=DevRestoreRehearsalTarget::open($database,(string)$this->option('expected-server'),
                (string)$this->option('source-server'),$revision);
            $db=$target->connection();
            config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
            $sessions=app(PlaySessions::class);
            $manual=app(ManualPlaytime::class);
            $consent=app(CommunityPlaytimeConsent::class);
            $prefix='rmarchiv-restore-'.substr($database,-12).'-';
            if ($phase==='prepare') {
                $stage='empty schema';
                $this->require(!file_exists($path)&&!is_link($path)
                    &&(int)$db->selectOne('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=?',[$database])->n===0
                    &&class_exists(ArchiveFixtures::class));
                $stage='synthetic migrations';
                $this->require(Artisan::call('migrate',['--force'=>true])===0);
                $stage='synthetic fixture';
                $this->require(!$db->table('users')->exists());
                $catalog=ArchiveFixtures::account($prefix.'catalog');
                $actors=[
                    'erased'=>ArchiveFixtures::account($prefix.'erased'),
                    'preserved'=>ArchiveFixtures::account($prefix.'preserved','admin'),
                    'deleted'=>ArchiveFixtures::account($prefix.'deleted'),
                ];
                $game=ArchiveFixtures::game($catalog);
                $db->table('users')->where('id',$catalog->id)->update(['banned_at'=>now()]);
                $key='00000000-0000-4000-8000-000000000677';
                Carbon::setTestNow(now('UTC')->startOfSecond());
                try {
                    $n=0;
                    foreach ($actors as $actor) {
                        $manual->replace($actor,$game['game'],['seconds'=>111*(++$n),'revision'=>0],0);
                        $consent->replace($actor,true,0,CommunityPlaytimeConsent::POLICY_VERSION,0);
                        $sessions->start($actor,$game['game'],$game['file'],$key,0);
                        Carbon::setTestNow(now('UTC')->addSeconds(15));
                        $receipt=$sessions->event($actor,$key,1,'heartbeat',0,$game['file']);
                        $this->require($receipt['seconds']===15&&$receipt['state']==='active');
                    }
                } finally {Carbon::setTestNow();}
                $ids=$target->assertSyntheticAccounts();
                $this->require(count($ids)===4&&$db->table('play_session_credits')->count()===3);
                ArchiveFixtures::savegame($actors['preserved'],$game['file']);
                $this->write($path,json_encode(['database'=>$database,'ids'=>$ids,'game'=>$game,
                    'preserved'=>$this->preserved($db,$ids['preserved']),
                    'unaffected'=>$this->unchangedTables($db)],JSON_THROW_ON_ERROR));
                $result=['accounts'=>4,'sessions'=>3,'credits'=>3,'manual'=>3];
            } else {
                $stage='fixture identity';
                $f=$this->manifest($path);
                $ids=$target->assertSyntheticAccounts();
                $this->require($f['database']===$database&&$ids===$f['ids']&&count($ids)===4);
                $this->require($this->unchangedTables($db)===$f['unaffected']);
                if ($phase==='erase') {
                    $stage='synthetic erasure';
                    $this->require($db->table('play_sessions')->count()===3
                        &&$db->table('play_session_credits')->count()===3
                        &&$db->table('user_manual_playtimes')->count()===3
                        &&$this->preserved($db,$ids['preserved'])===$f['preserved']);
                    $this->require(app(PlaytimePrivacy::class)->erase(User::findOrFail($ids['erased']),0)===1);
                    $consent->replace(User::findOrFail($ids['preserved']),false,1,CommunityPlaytimeConsent::POLICY_VERSION,0);
                    $this->require($db->table('users')->where('id',$ids['deleted'])->delete()===1);
                    $this->require(count($target->assertSyntheticAccounts())===3
                        &&$db->table('play_sessions')->count()===1&&$db->table('play_session_credits')->count()===1
                        &&$db->table('user_manual_playtimes')->count()===1
                        &&$this->preserved($db,$ids['preserved'])===$f['preserved']);
                    $result=['erased_accounts'=>2,'preserved_history'=>true];
                } elseif ($phase==='verify') {
                    $stage='reapplied state';
                    $this->require($db->table('play_sessions')->count()===1&&$db->table('play_session_credits')->count()===1
                        &&$db->table('user_manual_playtimes')->count()===1
                        &&$this->preserved($db,$ids['preserved'])===$f['preserved']
                        &&$db->table('play_sessions')->where('user_id',$ids['preserved'])->value('state')==='superseded'
                        &&!$db->table('playtime_community_consents')->where('enabled',true)->exists()
                        &&!$db->table('playtime_community_consents')->where('user_id',$ids['deleted'])->exists()
                        &&(int)$db->table('playtime_generations')->where('user_id',$ids['erased'])->value('generation')===2
                        &&(int)$db->table('playtime_generations')->where('user_id',$ids['preserved'])->value('generation')===1
                        &&(int)$db->table('playtime_community_consents')->where('user_id',$ids['preserved'])->value('revision')===3);
                    foreach (['erased','deleted'] as $role) {
                        $this->require(!$db->table('play_sessions')->where('user_id',$ids[$role])->exists()
                            &&!$db->table('user_manual_playtimes')->where('user_id',$ids[$role])->exists());
                    }
                    $stage='stale replay';
                    $key='00000000-0000-4000-8000-000000000677';
                    foreach ([0,1] as $generation) {
                        try {
                            $sessions->start(User::findOrFail($ids['erased']),$f['game']['game'],$f['game']['file'],$key,$generation);
                            throw new RuntimeException('Stale replay accepted.');
                        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                            $this->require($error->getStatusCode()===409);
                        }
                    }
                    $this->require($this->unchangedTables($db)===$f['unaffected']
                        &&$this->preserved($db,$ids['preserved'])===$f['preserved']);
                    $result=['erased_accounts'=>2,'preserved_history'=>true,'unaffected_tables_identical'=>true,'stale_replay_rejected'=>true];
                } else throw new RuntimeException('Unsupported synthetic fixture phase.');
            }
            $this->line(json_encode(['phase'=>$phase]+$result+['promotion_authorized'=>false],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Synthetic restore fixture refused or failed at '.$stage.'. Keep quarantined.');
            return self::FAILURE;
        }
    }
}
