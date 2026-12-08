<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RegistrationDefaults;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/** DEV-only, no existing account or catalog mutation, no emitted credentials. */
final class DevPrivacyDeliveryFixture extends Command
{
    protected $signature='qa:privacy-delivery-fixture {--force : Apply instead of preview}';
    protected $description='Create or verify the two reserved suspended privacy delivery QA subjects';

    private function check(bool $valid): void
    {
        if (!$valid) throw new \RuntimeException('Synthetic privacy fixture precondition failed.');
    }

    public function handle(): int
    {
        $stage='environment';
        try {
            $this->check($this->option('env')===null && !app()->environment('testing','production')
                && InternalQaCommandEnvironment::refusal()===null && config('app.url')==='https://dev.rmarchiv.de'
                && config('app.debug')===false && config('database.default')==='mysql');
            $stage='transactional schema';
            $tables=['users','user_settings','user_game_states','user_manual_playtimes'];
            $engines=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())
                ->whereIn('TABLE_NAME',$tables)->pluck('ENGINE','TABLE_NAME');
            foreach ($tables as $table) $this->check($engines->get($table)==='InnoDB');
            $stage='QA owner and game';
            $owner=User::where('name','RMArchiv-QA')->sole();
            $this->check(!$owner->isBanned()&&$owner->hasRole('owner'));
            $game=DB::table('games')->where('title','RMArchiv-QA-TEST genuine B1 MV ingress fixture')
                ->where('user_id',$owner->id)->where('internal_qa',1)->whereNull('deleted_at')->sole();
            $stage='lock';
            $lock=DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired',['rmarchiv.qa.privacy-delivery.734'],false);
            $this->check((int)($lock->acquired??0)===1);
            try {
                $receipt=DB::transaction(function () use ($game,&$stage) {
                    $result=[];$changed=false;
                    foreach (['a','b'] as $index=>$suffix) {
                        $stage='reserved subject '.$suffix;
                        $name='RMArchiv-QA-TEST-privacy-'.$suffix.'-734';
                        $email=$name.'@example.invalid';
                        $rows=DB::table('users')->where('name',$name)->orWhere('email',$email)->lockForUpdate()->get();
                        $note='RMArchiv-QA-TEST-privacy-note-'.$suffix.'-734';
                        if ($rows->isEmpty()) {
                            if (!$this->option('force')) {$result[$suffix]=null;continue;}
                            $now=now();
                            $id=DB::table('users')->insertGetId(['name'=>$name,'email'=>$email,
                                'password'=>Hash::make(bin2hex(random_bytes(32))),'is_admin'=>0,
                                'banned_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                            $subject=User::findOrFail($id);
                            app(RegistrationDefaults::class)->settings($subject);
                            DB::table('user_settings')->where('user_id',$id)->update(['is_banned'=>1]);
                            DB::table('user_game_states')->insert(['user_id'=>$id,'game_id'=>$game->id,
                                'status'=>'playing','favorite'=>1,'note'=>$note,'created_at'=>$now,'updated_at'=>$now]);
                            DB::table('user_manual_playtimes')->insert(['user_id'=>$id,'game_id'=>$game->id,
                                'seconds'=>101+$index,'revision'=>1,'created_at'=>$now,'updated_at'=>$now]);
                            $changed=true;
                        } else {
                            $this->check($rows->count()===1);
                            $row=$rows->first();
                            $this->check($row->name===$name&&$row->email===$email&&$row->banned_at!==null&&(int)$row->is_admin===0);
                            $id=(int)$row->id;
                        }
                        $subject=User::findOrFail($id);
                        $this->check($subject->isBanned()&&!$subject->hasRole('owner')&&!$subject->hasRole('admin')
                            && DB::table('user_settings')->where('user_id',$id)->where('is_banned',1)->count()===1
                            && DB::table('user_role_user')->where('user_id',$id)->count()===0
                            && DB::table('user_game_states')->where('user_id',$id)->count()===1
                            && DB::table('user_game_states')->where('user_id',$id)->where('game_id',$game->id)->where('note',$note)->count()===1
                            && DB::table('user_manual_playtimes')->where('user_id',$id)->count()===1
                            && DB::table('user_manual_playtimes')->where('user_id',$id)->where('game_id',$game->id)->where('seconds',101+$index)->count()===1);
                        $result[$suffix]=(int)$id;
                    }
                    return ['subjects'=>$result,'changed'=>$changed,'synthetic_only'=>true];
                });
            } finally {DB::selectOne('SELECT RELEASE_LOCK(?)',['rmarchiv.qa.privacy-delivery.734'],false);}
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Privacy QA fixture refused at '.$stage.'. No credentials emitted.');
            return self::FAILURE;
        }
    }
}
