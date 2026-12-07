<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlayerArchive;
use App\Support\DevMvQaProbe as Fixture;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** Install only the pinned synthetic CI artifact into its own internal QA game. */
final class InstallDevMvQaFixture extends Command
{
    protected $signature = 'qa:mv-fixture {source : Private artifact path} {sha256 : Independently verified CI archive digest} {--force : Apply instead of preview}';
    protected $description = 'Install or verify the reserved, licensed DEV MV QA fixture';

    private string $stage = 'environment';

    private function check(bool $ok): void
    {
        if (!$ok) throw new \DomainException('DEV MV fixture precondition failed.');
    }

    private function verifiedBytes(string $source, string $pin): string
    {
        $root = storage_path('app/private');
        $this->check(realpath($root) === $root && realpath($source) === $source
            && str_starts_with($source,$root.'/') && is_file($source) && !is_link($source)
            && preg_match('/\A[a-f0-9]{64}\z/',$pin)===1);
        $stat = lstat($source);
        $this->check($stat['nlink']===1 && $stat['size']>0 && $stat['size']<=10*1024*1024
            && ($stat['mode'] & 0077)===0);
        $bytes = file_get_contents($source);
        $this->check(is_string($bytes) && hash_equals($pin,hash('sha256',$bytes)));
        $zip = new ZipArchive();
        $this->check($zip->open($source,ZipArchive::RDONLY)===true);
        try {
            $reader=app(PlayerArchive::class);
            $manifest='www/licenses/FILE-SHA256.json';
            $hashes=json_decode($reader->readOpenMember($zip,$manifest),true,512,JSON_THROW_ON_ERROR);
            $this->check(is_array($hashes) && count($hashes)+1===$zip->numFiles && $zip->numFiles<=200);
            $actual=[];
            for ($i=0;$i<$zip->numFiles;$i++) {
                $name=$zip->getNameIndex($i);
                $this->check(is_string($name) && str_starts_with($name,'www/') && !isset($actual[$name]));
                $actual[$name]=true;
                if ($name===$manifest) continue;
                $expected=$hashes[substr($name,4)]??null;
                $this->check(is_string($expected) && hash_equals($expected,hash('sha256',$reader->readOpenMember($zip,$name))));
            }
            $this->check(isset($actual[$manifest],$actual['www/index.html'],$actual['www/js/rpg_core.js'],
                $actual['www/data/Map001.json'],$actual['www/licenses/ORIGINAL-ASSETS.txt']));
            $this->check(json_decode($reader->readOpenMember($zip,'www/licenses/SOURCES.json'),true,512,JSON_THROW_ON_ERROR)
                ===json_decode(file_get_contents(base_path('scripts/mv-b1-sources.json')),true,512,JSON_THROW_ON_ERROR));
        } finally { $zip->close(); }
        $this->check(hash_equals($pin,hash_file('sha256',$source)));
        return $bytes;
    }

    public function handle(): int
    {
        try {
            $testing=app()->environment('testing');
            if ($testing) {
                $this->check(getenv('RMARCHIV_TEST_ISOLATED')==='1');
                foreach (['mysql','tracker','testing'] as $name) {
                    $connection=config('database.connections.'.$name);
                    $this->check($connection['database']==='rmarchiv_test' && $connection['username']==='rmarchiv_test'
                        && in_array($connection['host'],['127.0.0.1','rmarchiv-test-db'],true));
                }
            }
            $this->check($this->option('env')===null && InternalQaCommandEnvironment::refusal()===null
                && !app()->environment('production')
                && config('app.url')==='https://dev.rmarchiv.de'
                && config('app.debug')===false
                && config('player.mv_runtime_enabled')===false
                && config('player.mv_runtime_ingress_verified')===false
                && config('player.mv_dev_qa_probe_until')===null
                && config('database.default')==='mysql');
            $this->stage='transactional schema';
            $tables=DB::select("SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('games','games_files','player_indexjson')");
            $this->check(count($tables)===3 && count(array_filter($tables,fn($row)=>$row->engine==='InnoDB'))===3);
            $this->stage='pinned archive';
            $bytes=$this->verifiedBytes((string)$this->argument('source'),(string)$this->argument('sha256'));
            $this->stage='QA owner';
            $owners=User::where('name',Fixture::OWNER)->get();
            $this->check($owners->count()===1);
            $owner=$owners->first();
            $this->check($owner->name===Fixture::OWNER && !$owner->isBanned() && $owner->hasRole('owner'));
            $this->stage='archive directory';
            $disk=Storage::disk('local');
            $root=realpath($disk->path(''));
            $dir=realpath($disk->path('games'));
            $this->check($root!==false && $dir===$root.'/games');
            $path=$dir.'/'.basename(Fixture::ARCHIVE);
            $connection=DB::connection();
            $this->stage='fixture lock';
            $lock=$connection->selectOne('SELECT GET_LOCK(?, 10) AS acquired',['rmarchiv.qa.mv.721'],false);
            $this->check((int)($lock->acquired??0)===1);
            try {
                $result=DB::transaction(function () use ($owner,$path,$bytes) {
                    $this->stage='reserved fixture inventory';
                    $parents=DB::table('games')->where('title',Fixture::TITLE)->lockForUpdate()->get();
                    $files=DB::table('games_files')->where('filename',Fixture::ARCHIVE)
                        ->orWhere('release_version',Fixture::VERSION)->lockForUpdate()->get();
                    if ($parents->count()===1 && $files->count()===1) {
                        $file=\App\Models\GamesFile::findOrFail($files->first()->id);
                        $this->check(Fixture::matches($owner,$file) && (int)$file->forbidden===0
                            && (int)$file->game_id===(int)$parents->first()->id && is_file($path) && !is_link($path)
                            && lstat($path)['nlink']===1 && hash_equals(hash('sha256',$bytes),hash_file('sha256',$path))
                            && (int)$file->filesize===strlen($bytes));
                        $index=DB::table('player_indexjson')->where('gamefile_id',$file->id)->get();
                        $this->check($index->count()===1 && $index->first()->key==='mv' && $index->first()->value==='www/');
                        return ['changed'=>false,'game'=>(int)$file->game_id,'file'=>(int)$file->id];
                    }
                    $this->check($parents->isEmpty() && $files->isEmpty() && !file_exists($path) && !is_link($path));
                    $parent=DB::table('games')->where('id',3794)->where('user_id',$owner->id)
                        ->where('internal_qa',1)->whereNull('deleted_at')->lockForUpdate()->first();
                    $this->check($parent!==null && in_array($parent->title,['RMArchiv-QA-TEST-570 GAME','RMArchiv-QA-TEST-570 GAME (synthetic)'],true)
                        && DB::table('games_files_types')->where('id',1)->exists());
                    if (!$this->option('force')) return ['changed'=>false,'would_create'=>true];
                    // Do not change any historical QA parent, lookup or existing archive.
                    $now=now();
                    $this->stage='insert synthetic game';
                    $game=DB::table('games')->insertGetId([
                        'title'=>Fixture::TITLE,'subtitle'=>'Synthetic licensed B1 acceptance only',
                        'desc_md'=>'Internal synthetic QA fixture.','desc_html'=>'<p>Internal synthetic QA fixture.</p>',
                        'website_url'=>'','user_id'=>$owner->id,'views'=>0,'release_date'=>'2026-12-07',
                        'maker_id'=>$parent->maker_id,'lang_id'=>$parent->lang_id,'license_id'=>$parent->license_id,
                        // Older installed schemas require these without defaults.
                        'youtube'=>'','atelier_id'=>0,'release_type'=>$parent->release_type,'desc_md_translation'=>'',
                        'is_banned'=>0,'is_banned_reason'=>'','is_banned_at'=>'2000-01-01 00:00:00',
                        'invisible_on_start_page'=>1,'client_visible'=>0,'nsfw'=>0,'comments'=>0,'voteup'=>0,'votedown'=>0,
                        'avg'=>'0','internal_qa'=>1,'created_at'=>$now,'updated_at'=>$now,
                    ]);
                    $this->stage='insert synthetic game file';
                    $file=DB::table('games_files')->insertGetId([
                        'game_id'=>$game,'filesize'=>strlen($bytes),'extension'=>'zip','release_type'=>1,
                        'release_version'=>Fixture::VERSION,'release_year'=>2026,'release_month'=>12,'release_day'=>7,
                        'user_id'=>$owner->id,'filename'=>Fixture::ARCHIVE,'downloadcount'=>0,'forbidden'=>0,
                        'reason'=>Fixture::VERSION,'language_id'=>$parent->lang_id,'created_at'=>$now,'updated_at'=>$now,
                    ]);
                    $this->stage='insert synthetic player index';
                    // The historical DEV schema has a NOT NULL filename. Use
                    // the actual archive root, matching native index builder semantics.
                    DB::table('player_indexjson')->insert(['gamefile_id'=>$file,'key'=>'mv','value'=>'www/',
                        'filename'=>'www/','created_at'=>$now,'updated_at'=>$now]);
                    // Exclusive creation, no existing file can be overwritten. On uncertain
                    // transaction failure preserve the reserved bytes for operator inspection.
                    $this->stage='exclusive synthetic archive write';
                    $fp=@fopen($path,'xb');
                    $this->check(is_resource($fp));
                    try {
                        $this->check(fwrite($fp,$bytes)===strlen($bytes) && fflush($fp) && fsync($fp));
                    } finally {fclose($fp);}
                    $this->check(hash_equals(hash('sha256',$bytes),hash_file('sha256',$path)));
                    return ['changed'=>true,'game'=>$game,'file'=>$file];
                });
                $this->stage='committed fixture receipt';
                $this->line(json_encode($result,JSON_THROW_ON_ERROR));
            } finally { $connection->selectOne('SELECT RELEASE_LOCK(?) AS released',['rmarchiv.qa.mv.721'],false); }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('DEV MV fixture refused at '.$this->stage.'. Inspect reserved fixture state before retrying.');
            return self::FAILURE;
        }
    }
}
