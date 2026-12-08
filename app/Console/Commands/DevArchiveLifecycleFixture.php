<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Additive DEV-only visual fixture. Never withdraw or restore a live record. */
final class DevArchiveLifecycleFixture extends Command
{
    protected $signature = 'qa:archive-lifecycle-fixture {--force : Apply instead of preview}';
    protected $description = 'Create or verify the reserved synthetic archive lifecycle UI fixture';
    private const TITLE = 'RMArchiv-QA-TEST archive lifecycle 462';
    private const STATES = ['active', 'blocked', 'missing'];
    private const SHA = '12296e4aba5baf86e0396d0b81e4ad6b0319e68c9fd657a5f2edd1e2aa0d5bca';
    private const ZIP = 'UEsDBBQAAAAAAAAAIShOMbyrJwAAACcAAAALAAAAZml4dHVyZS50eHRSTUFyY2hpdi1RQS1URVNUIGFyY2hpdmUgbGlmZWN5Y2xlIDQ2MgpQSwECFAMUAAAAAAAAACEoTjG8qycAAAAnAAAACwAAAAAAAAAAAAAAgAEAAAAAZml4dHVyZS50eHRQSwUGAAAAAAEAAQA5AAAAUAAAAAAA';
    private const MARKER = 'RMArchiv-QA-TEST 462 ';

    private function check(bool $valid): void
    {
        if (!$valid) throw new \RuntimeException('Synthetic archive lifecycle fixture precondition failed.');
    }

    private function filename(string $state): string
    {
        return 'games/RMArchiv-QA-TEST-462-'.$state.'.zip';
    }

    public function handle(): int
    {
        $stage = 'environment';
        try {
            $this->check($this->option('env')===null && !app()->environment('testing','production')
                && InternalQaCommandEnvironment::refusal()===null && config('app.url')==='https://dev.rmarchiv.de'
                && config('app.debug')===false && config('database.default')==='mysql');
            $stage = 'transactional schema and QA identity';
            $engines=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())
                ->whereIn('TABLE_NAME',['games','games_files'])->pluck('ENGINE','TABLE_NAME');
            $this->check($engines->count()===2 && $engines->get('games')==='InnoDB' && $engines->get('games_files')==='InnoDB');
            $owner=User::where('name','RMArchiv-QA')->sole();
            $this->check($owner->name==='RMArchiv-QA' && !$owner->isBanned() && $owner->hasRole('owner')
                && $owner->hasPermission('admin-games') && $owner->hasPermission('create-games'));
            $parent=DB::table('games')->where('title','RMArchiv-QA-TEST genuine B1 MV ingress fixture')
                ->where('user_id',$owner->id)->where('internal_qa',1)->whereNull('deleted_at')->sole();
            $this->check(DB::table('games_files_types')->where('id',1)->exists());
            $disk=Storage::disk('local');
            $root=realpath($disk->path(''));
            $dir=realpath($disk->path('games'));
            $this->check($root!==false && $dir===$root.'/games');
            $bytes=base64_decode(self::ZIP,true);
            $this->check(is_string($bytes) && hash_equals(self::SHA,hash('sha256',$bytes)));
            $stage='reserved fixture lock';
            $lock=DB::selectOne('SELECT GET_LOCK(?, 10) AS acquired',['rmarchiv.qa.archive-lifecycle.462'],false);
            $this->check((int)($lock->acquired??0)===1);
            try {
                $receipt=DB::transaction(function () use ($owner,$parent,$disk,$bytes,&$stage) {
                    $stage='reserved fixture inventory';
                    $parents=DB::table('games')->where('title',self::TITLE)->lockForUpdate()->get();
                    $files=DB::table('games_files')->whereIn('filename',array_map($this->filename(...),self::STATES))
                        ->orWhereIn('release_version',array_map(fn($s)=>self::MARKER.$s,self::STATES))->lockForUpdate()->get();
                    if ($parents->count()===1) {
                        $game=$parents->first();
                        $this->check($game->title===self::TITLE && (int)$game->user_id===(int)$owner->id
                            && (int)$game->internal_qa===1 && (int)$game->client_visible===0 && $game->deleted_at===null
                            && $files->count()===3 && DB::table('games_files')->where('game_id',$game->id)->count()===3);
                        $ids=[];
                        foreach (self::STATES as $state) {
                            $file=$files->firstWhere('filename',$this->filename($state));
                            $this->check($file!==null && (int)$file->game_id===(int)$game->id && (int)$file->user_id===(int)$owner->id
                                && $file->release_version===self::MARKER.$state && $file->extension==='zip'
                                && (int)$file->filesize===strlen($bytes) && (int)$file->downloadcount===0
                                && (int)$file->forbidden===($state==='blocked'?1:0)
                                && ($file->deleted_at===null)===($state==='active'));
                            $path=$disk->path($this->filename($state));
                            $this->check($state==='missing' ? !file_exists($path)&&!is_link($path)
                                : realpath($path)===$path && is_file($path) && !is_link($path)
                                    && lstat($path)['nlink']===1 && hash_equals(self::SHA,hash_file('sha256',$path)));
                            $ids[$state]=(int)$file->id;
                        }
                        return ['changed'=>false,'game'=>(int)$game->id,'files'=>$ids,'synthetic_only'=>true];
                    }
                    $this->check($parents->isEmpty() && $files->isEmpty());
                    foreach (self::STATES as $state) {
                        $path=$disk->path($this->filename($state));
                        $this->check(!file_exists($path)&&!is_link($path));
                    }
                    if (!$this->option('force')) return ['changed'=>false,'would_create'=>true,'synthetic_only'=>true];
                    $now=now();
                    $stage='insert reserved internal QA game';
                    $game=DB::table('games')->insertGetId([
                        'title'=>self::TITLE,'subtitle'=>'Synthetic archive lifecycle UI only',
                        'desc_md'=>'Internal synthetic QA fixture.','desc_html'=>'<p>Internal synthetic QA fixture.</p>',
                        'website_url'=>'','user_id'=>$owner->id,'views'=>0,'release_date'=>'2026-12-08',
                        'maker_id'=>$parent->maker_id,'lang_id'=>$parent->lang_id,'license_id'=>$parent->license_id,
                        'youtube'=>'','atelier_id'=>0,'release_type'=>$parent->release_type,'desc_md_translation'=>'',
                        'is_banned'=>0,'is_banned_reason'=>'','is_banned_at'=>'2000-01-01 00:00:00',
                        'invisible_on_start_page'=>1,'client_visible'=>0,'nsfw'=>0,'comments'=>0,'voteup'=>0,'votedown'=>0,
                        'avg'=>'0','internal_qa'=>1,'created_at'=>$now,'updated_at'=>$now,
                    ]);
                    $ids=[];
                    foreach (self::STATES as $state) {
                        $stage='insert reserved '.$state.' version';
                        $ids[$state]=DB::table('games_files')->insertGetId([
                            'game_id'=>$game,'filesize'=>strlen($bytes),'extension'=>'zip','release_type'=>1,
                            'release_version'=>self::MARKER.$state,'release_year'=>2026,'release_month'=>12,'release_day'=>8,
                            'user_id'=>$owner->id,'filename'=>$this->filename($state),'downloadcount'=>0,
                            'forbidden'=>(int)($state==='blocked'),'reason'=>$state==='blocked'?'Synthetic QA restriction':'',
                            'language_id'=>$parent->lang_id,'deleted_at'=>$state==='active'?null:$now,'created_at'=>$now,'updated_at'=>$now,
                        ]);
                        if ($state==='missing') continue;
                        // Exclusive creation only. A partial failure preserves reserved bytes;
                        // subsequent previews refuse drift rather than overwrite or delete.
                        $fp=@fopen($disk->path($this->filename($state)),'xb');
                        $this->check(is_resource($fp));
                        try { $this->check(fwrite($fp,$bytes)===strlen($bytes) && fflush($fp) && fsync($fp)); }
                        finally { fclose($fp); }
                        $this->check(hash_equals(self::SHA,hash_file('sha256',$disk->path($this->filename($state)))));
                    }
                    return ['changed'=>true,'game'=>$game,'files'=>$ids,'synthetic_only'=>true];
                });
                $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            } finally { DB::selectOne('SELECT RELEASE_LOCK(?)',['rmarchiv.qa.archive-lifecycle.462'],false); }
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Archive lifecycle QA fixture refused at '.$stage.'. No existing record or file overwritten.');
            return self::FAILURE;
        }
    }
}
