<?php

declare(strict_types=1);

namespace Tests;

use App\Services\HistoricalQaBackupEvidence;
use DomainException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

final class HistoricalQaBackupEvidenceTest extends TestCase
{
    private string $folder;
    private array $source;
    private array $restore;
    private array $current;
    private array $receipt;
    private string $pin;
    private int $now;
    private const TABLES = ['developer','games','games_files','internal_qa_audit','internal_qa_developer_audit',
        'migrations','qa_duplicate_fixture_events','screenshots'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = time();
        $this->folder = sys_get_temp_dir().'/rm-qa-evidence-'.bin2hex(random_bytes(12));
        mkdir($this->folder,0700);
        chmod($this->folder,0700);
        $media = [];
        foreach (['file:5116','file:5117','file:5118','file:5120','screenshot:18673','screenshot:18674'] as $name) {
            $media[$name] = ['bytes'=>12,'sha256'=>str_repeat('d',64)];
        }
        $media['file:5119'] = null;
        $this->source = [
            'version'=>1,'mode'=>'historical-backup-inventory','captured_at'=>$this->stamp(600),
            'database'=>'rmarchiv_test','server_fingerprint'=>str_repeat('1',64),'server_version'=>'10.11-MariaDB','owner'=>42,
            'preview'=>['digest'=>str_repeat('a',64),'preserved_digest'=>str_repeat('b',64),
                'changes'=>['games'=>2,'developers'=>2],'counts'=>['games'=>2,'developers'=>2]],
            'tables'=>array_fill_keys(self::TABLES,['schema_sha256'=>str_repeat('c',64),'checksum'=>'123','rows'=>2]),
            'media'=>$media,
        ];
        $this->restore = array_replace($this->source,['server_fingerprint'=>str_repeat('2',64),'captured_at'=>$this->stamp(360)]);
        $this->current = array_replace($this->source,['captured_at'=>$this->stamp(60)]);
        $this->receipt = [
            'version'=>1,'scope'=>'historical-qa-dev','revision'=>str_repeat('3',40),
            'dump_exit'=>0,'restore_exit'=>0,'writers_quiesced'=>true,'restore_isolated'=>true,
            'source_identity_verified'=>true,'restore_identity_verified'=>true,
            'dump_completed_at'=>$this->stamp(540),'restore_completed_at'=>$this->stamp(420),'created_at'=>$this->stamp(300),
            'expected_tables'=>self::TABLES,'sql_objects'=>['views'=>0,'routines'=>0,'triggers'=>0,'events'=>0],
        ];
        $this->write('backup.sql',"-- synthetic complete SQL artifact\n");
        $this->seal();
    }

    protected function tearDown(): void
    {
        if (isset($this->folder)) File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function stamp(int $seconds): string
    {
        return gmdate('Y-m-d\TH:i:s\Z',$this->now-$seconds);
    }

    private function write(string $name, string $raw): string
    {
        file_put_contents($this->folder.'/'.$name,$raw);
        chmod($this->folder.'/'.$name,0600);
        return hash('sha256',$raw);
    }

    private function writeJson(string $name, array $data): string
    {
        return $this->write($name,json_encode($data,JSON_THROW_ON_ERROR));
    }

    private function seal(): void
    {
        $this->receipt['source_sha256'] = $this->writeJson('source.json',$this->source);
        $this->receipt['restore_sha256'] = $this->writeJson('restore.json',$this->restore);
        $this->writeJson('current.json',$this->current);
        $this->receipt['dump_sha256'] = hash_file('sha256',$this->folder.'/backup.sql');
        $this->receipt['restore_input_sha256'] = $this->receipt['dump_sha256'];
        clearstatcache(true,$this->folder.'/backup.sql');
        $this->receipt['dump_bytes'] = filesize($this->folder.'/backup.sql');
        $this->pin = $this->writeJson('receipt.json',$this->receipt);
    }

    private function args(): array
    {
        return ['directory'=>$this->folder,'--expected-source'=>str_repeat('1',64),'--expected-database'=>'rmarchiv_test',
            '--expected-owner'=>'42','--expected-revision'=>str_repeat('3',40),'--receipt-sha256'=>$this->pin];
    }

    private function verify(?\Closure $clock = null): array
    {
        return app(HistoricalQaBackupEvidence::class)->verify($this->folder,str_repeat('1',64),'rmarchiv_test',42,
            str_repeat('3',40),$this->pin,$clock ?? fn ()=>$this->now);
    }

    private function rejected(string $message): void
    {
        $this->assertSame(1,Artisan::call('qa:verify-historical-backup',$this->args()));
        $this->assertStringContainsString($message,Artisan::output());
    }

    public function test_artisan_verifies_valid_evidence_without_authorizing_transfer(): void
    {
        // Source and restore JSON object field order is deliberately different.
        $this->restore['tables'] = array_reverse($this->restore['tables'],true);
        $this->seal();
        $this->assertSame(0,Artisan::call('qa:verify-historical-backup',$this->args()));
        $this->assertSame(['result'=>'backup-evidence-matches','tables'=>8,'preview_digest'=>str_repeat('a',64),
            'transfer_authorized'=>false],json_decode(Artisan::output(),true,512,JSON_THROW_ON_ERROR));
    }

    public function test_expired_source_and_current_are_rejected(): void
    {
        $this->source['captured_at']=$this->stamp(3601);
        $this->seal();
        $this->rejected('stale');
        $this->source['captured_at']=$this->stamp(600);
        $this->receipt['created_at']=$this->stamp(320);
        $this->current['captured_at']=$this->stamp(301);
        $this->seal();
        $this->rejected('stale');
    }

    public function test_exact_boundaries_and_expiration_during_hash(): void
    {
        $this->source['captured_at']=$this->stamp(3600);
        $this->current['captured_at']=$this->stamp(300);
        $this->seal();
        $this->assertFalse($this->verify()['transfer_authorized']);
        $calls=0;
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('stale');
        $this->verify(function () use (&$calls) { return $this->now+($calls++ ? 1 : 0); });
    }

    public function test_wrong_receipt_pin_and_tampered_dump_and_source(): void
    {
        $pin=$this->pin;
        $this->pin=str_repeat('0',64);
        $this->rejected('Receipt hash');
        $this->pin=$pin;
        $this->write('backup.sql',"-- tampered SQL artifact\n");
        $this->rejected('SQL artifact');
        $this->write('backup.sql',"-- synthetic complete SQL artifact\n");
        $this->source['tables']['games']['rows']++;
        $this->writeJson('source.json',$this->source);
        $this->rejected('inventory hash');
    }

    public function test_current_and_restore_drift_and_same_instance_are_rejected(): void
    {
        foreach (['current','restore'] as $target) {
            foreach (['tables','media','preview'] as $field) {
                $old=$this->$target;
                if ($field==='tables') $this->{$target}['tables']['games']['checksum']='999';
                if ($field==='media') $this->{$target}['media']['file:5117']['sha256']=str_repeat('e',64);
                if ($field==='preview') $this->{$target}['preview']['digest']=str_repeat('e',64);
                $this->seal();
                $this->rejected($field.' inventory differs');
                $this->$target=$old;
            }
        }
        $this->restore['server_fingerprint']=$this->source['server_fingerprint'];
        $this->seal();
        $this->rejected('different instance');
    }

    public function test_attestations_identity_and_privileged_objects_fail_closed(): void
    {
        foreach (['writers_quiesced','restore_isolated','source_identity_verified','restore_identity_verified','dump_exit','restore_exit'] as $key) {
            $old=$this->receipt[$key];
            $this->receipt[$key]=is_bool($old)?false:1;
            $this->seal();
            $this->rejected('attestation');
            $this->receipt[$key]=$old;
        }
        $this->receipt['expected_tables'][]='unknown_table';
        $this->seal();
        $this->rejected('privileged inventory');
        $this->receipt['expected_tables']=self::TABLES;
        $this->receipt['sql_objects']['routines']=1;
        $this->seal();
        $this->rejected('SQL object inventory');
        $this->receipt['sql_objects']['routines']=0;
        $this->current['owner']=43;
        $this->seal();
        $this->rejected('identity differs');
    }

    public function test_future_and_out_of_order_timestamps_and_invalid_types(): void
    {
        $this->current['captured_at']=$this->stamp(-60);
        $this->seal();
        $this->rejected('timestamps');
        $this->current['captured_at']=$this->stamp(60);
        $this->receipt['restore_completed_at']=$this->stamp(601);
        $this->seal();
        $this->rejected('timestamps');
        $this->receipt['restore_completed_at']=$this->stamp(420);
        $this->current['preview']['changes']['games']='2';
        $this->seal();
        $this->rejected('unclassified baseline');
    }

    public function test_duplicate_keys_including_escaped_and_nested_are_rejected(): void
    {
        $raw=json_encode($this->current,JSON_THROW_ON_ERROR);
        $this->write('current.json',substr($raw,0,-1).',"ow\u006eer":42}');
        $this->rejected('Duplicate JSON field');
        $this->write('current.json',str_replace('"rows":2','"rows":2,"rows":2',$raw));
        $this->rejected('Duplicate JSON field');
    }

    public function test_unsafe_permissions_symlink_hardlink_and_missing_artifact_are_rejected(): void
    {
        $current=$this->folder.'/current.json';
        chmod($current,0644);
        $this->rejected('private regular file');
        chmod($current,0600);
        link($current,$this->folder.'/hardlink');
        $this->rejected('private regular file');
        unlink($this->folder.'/hardlink');
        unlink($current);
        symlink($this->folder.'/source.json',$current);
        $this->rejected('private regular file');
        unlink($current);
        $this->rejected('private regular file');
    }

    public function test_missing_required_table_media_or_noncanonical_directory(): void
    {
        $old=$this->current;
        unset($this->current['tables']['games']);
        $this->seal();
        $this->rejected('Required application table');
        $this->current=$old;
        unset($this->current['media']['file:5119']);
        $this->seal();
        $this->rejected('evidence fields');
        $this->current=$old;
        $this->seal();
        $args=$this->args();
        $args['directory']=$this->folder.'/../'.basename($this->folder);
        $this->assertSame(1,Artisan::call('qa:verify-historical-backup',$args));
        $this->assertStringContainsString('Canonical private directory',Artisan::output());
    }
}
