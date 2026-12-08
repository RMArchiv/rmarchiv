<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Services\ContentAttachments;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Isolated synthetic restore capability; never a normal web authorization. */
final class JournalRestoreContext
{
    private function __construct(
        private readonly ?DevRestoreRehearsalTarget $target,
        private readonly string $storage,
    ) {}

    public static function dev(DevRestoreRehearsalTarget $target,string $storage): self
    {
        $context=new self($target,$storage);
        $context->connection();
        $context->configureStorage();
        return $context;
    }

    public static function ci(string $storage): self
    {
        $context=new self(null,$storage);
        $context->connection();
        $context->configureStorage();
        return $context;
    }

    public function connection(): Connection
    {
        if ($this->target!==null) {
            $db=$this->target->connection();
            $this->target->assertSyntheticAccounts();
        } else {
            $db=DB::connection('mysql');
            if (!app()->runningInConsole() || !app()->environment('testing')
                || getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
                || getenv('RMARCHIV_RESTORE_CI')!=='1' || config('database.default')!=='mysql'
                || $db->getDatabaseName()!=='rmarchiv_test' || $db->getConfig('username')!=='rmarchiv_test'
                || $db->getConfig('host')!=='127.0.0.1' || config('session.driver')!=='array'
                || config('cache.default')!=='array' || config('mail.default')!=='array') {
                throw new RuntimeException('Journal replay requires disposable CI or a named DEV clone.');
            }
            $rows=$db->table('users')->select('id','name','email')->limit(5)->get();
            $roles=[];
            foreach ($rows as $row) {
                if (!preg_match('/\Aci-db-journal-(catalog|erased|preserved|deleted)\z/',$row->name,$match)
                    || $row->email!==$row->name.'@example.invalid' || isset($roles[$match[1]])) {
                    throw new RuntimeException('Unexpected synthetic journal account.');
                }
                $roles[$match[1]]=true;
            }
            if (!isset($roles['catalog'],$roles['erased'],$roles['preserved'])) {
                throw new RuntimeException('Incomplete synthetic journal accounts.');
            }
        }
        if (config('playtime.community_public_enabled')!==false
            || config('playtime.community_aggregation_enabled')!==false || config('oidc.enabled')) {
            throw new RuntimeException('Offline restore feature boundary required.');
        }
        return $db;
    }

    public function actor(User $actor): User
    {
        $this->connection();
        return User::findOrFail($actor->id);
    }

    /** The only writable storage root is a separately provisioned synthetic restore mount. */
    public function configureStorage(): void
    {
        $this->connection();
        $path=DevRestoreRehearsalTarget::privateDirectory($this->storage);
        if ($this->target!==null) {
            if ($path!=='/restore-storage') throw new RuntimeException('Dedicated clone storage mount required.');
            $writable=false;
            foreach (@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES)?:[] as $line) {
                $fields=explode(' ',$line);
                if (($fields[4]??null)===$path && in_array('rw',explode(',',$fields[5]??''),true)) $writable=true;
            }
            if (!$writable) throw new RuntimeException('Clone storage must be mounted separately.');
        } elseif ($path!==realpath((string)getenv('RUNNER_TEMP')).'/rm-db-journal-restore/storage') {
            throw new RuntimeException('Unexpected CI restore storage.');
        }
        if (realpath($path.'/images')!==$path.'/images'||!is_dir($path.'/images')) {
            throw new RuntimeException('Restored attachment inventory unavailable.');
        }
        config(['filesystems.disks.'.ContentAttachments::DISK=>['driver'=>'local','root'=>$path,'visibility'=>'private','throw'=>true]]);
        Storage::forgetDisk(ContentAttachments::DISK);
    }
}
