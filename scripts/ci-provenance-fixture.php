<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_TEST_HOST') !== '127.0.0.1'
    || getenv('RMARCHIV_TEST_ISOLATED') !== '1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only the disposable CI browser environment is permitted.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\ArchiveFixity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ArchiveFixtures;

function requireProvenanceFixture(bool $condition,string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
requireProvenanceFixture($app->environment('testing') && config('database.default')==='mysql'
    && config('session.isolated')===true && !config('oidc.enabled'), 'Unsafe browser fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    requireProvenanceFixture($connection['host']==='127.0.0.1' && $connection['database']==='rmarchiv_test'
        && $connection['username']==='rmarchiv_test','Unsafe browser fixture database.');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-provenance-fixture.json';
$auditPath=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-provenance-cleanup.json';
$title='RMArchiv-QA-TEST provenance acceptance 608';
$filename='games/RMArchiv-QA-TEST-provenance-608.zip';
$label='CI private provenance source 608';
$evidence=['CI PRIVATE 608 first <script>','CI PRIVATE 608 correction rejected','CI PRIVATE 608 final correction'];
$mode=$argv[1]??'';
function exclusiveJson(string $path,array $data): void
{
    $previous=umask(0077);
    try {
        $fp=fopen($path,'xb');
        requireProvenanceFixture(is_resource($fp),'Cannot create private fixture file.');
        $json=json_encode($data,JSON_THROW_ON_ERROR);
        requireProvenanceFixture(fwrite($fp,$json)===strlen($json)&&fflush($fp),'Cannot write private fixture file.');
        fclose($fp);
    } finally {umask($previous);}
}

if ($mode==='setup') {
    requireProvenanceFixture(!file_exists($path)&&!file_exists($auditPath)
        && !DB::table('games')->where('title',$title)->exists()
        && !DB::table('archive_sources')->exists()&&!Storage::disk('local')->exists($filename),
        'Unexpected pre-existing CI provenance fixture.');
    $fixture=DB::transaction(function () use ($title,$filename) {
        $accounts=[];
        foreach (['owner','admin','moderator','member'] as $role) {
            $name='ci-provenance-'.$role;
            requireProvenanceFixture(!DB::table('users')->where('name',$name)->exists(),'Unexpected existing CI account.');
            $account=ArchiveFixtures::account($name,$role);
            DB::table('user_settings')->where('user_id',$account->id)->update(['language'=>'']);
            $accounts[$role]=['id'=>$account->id,'email'=>$name.'@example.invalid'];
        }
        $entry=ArchiveFixtures::game(\App\Models\User::findOrFail($accounts['owner']['id']));
        DB::table('games')->where('id',$entry['game'])->update(['title'=>$title]);
        DB::table('games_files')->where('id',$entry['file'])->update(['filename'=>$filename,'release_version'=>'RMArchiv-QA-TEST-608']);
        return $entry+['accounts'=>$accounts,'password'=>'fixture-password-not-for-deployment'];
    });
    // Save exact identifiers before creating bytes or receipts so cleanup can run after a partial setup.
    exclusiveJson($path,$fixture);
    $bytes=ArchiveFixtures::zipBytes('Synthetic provenance browser evidence 608');
    requireProvenanceFixture(Storage::disk('local')->put($filename,$bytes),'Cannot create synthetic archive.');
    DB::table('games_files')->where('id',$fixture['file'])->update(['filesize'=>strlen($bytes)]);
    config(['preservation.fixity_enabled'=>true]);
    $fixity=app(ArchiveFixity::class);
    requireProvenanceFixture($fixity->check($fixture['file'],(string)Str::uuid())['status']==='reference','Reference missing.');
    requireProvenanceFixture($fixity->check($fixture['file'],(string)Str::uuid())['status']==='matched','Match missing.');
    echo "Isolated provenance fixture ready with four independent accounts and two real fixity receipts.\n";
} elseif ($mode==='cleanup') {
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $game=(int)$f['game'];$file=(int)$f['file'];
    requireProvenanceFixture(DB::table('games')->where('id',$game)->where('title',$title)->exists()
        && DB::table('games_files')->where('id',$file)->where('game_id',$game)->where('filename',$filename)->exists(),
        'Exact fixture identity not confirmed.');
    $rows=DB::table('archive_sources')->where('game_id',$game)->orderBy('id')->get();
    $checks=DB::table('archive_file_checks')->where('gamefile_id',$file)->orderBy('id')->get();
    $owner=(int)$f['accounts']['owner']['id'];$admin=(int)$f['accounts']['admin']['id'];
    $expected=$rows->count()===3&&$checks->count()===2;
    if ($expected) {
        foreach ($rows as $i=>$row) {
            $expected=$expected && (int)$row->gamefile_id===$file && $row->kind==='original_file'
                && $row->source_label===$label && $row->evidence===$evidence[$i]
                && $row->original_name==='synthetic-original.zip' && $row->source_url==='https://example.invalid/ci-provenance-608'
                && (string)$row->source_date==='2000-01-01' && $row->visibility==='private'
                && $row->status===['approved','rejected','approved'][$i] && (int)$row->revision===3
                && (int)$row->recorded_by===$owner && (int)$row->reviewed_by===$admin
                && $row->reviewed_at!==null && $row->withdrawn_at!==null
                && (int)$row->withdrawn_by===($i===2?$admin:$owner)
                && $row->withdrawal_reason===($i===2?'CI synthetic withdrawal 608':'superseded')
                && (int)$row->original_check_id===(int)$checks[1]->id
                && ($i===0?$row->supersedes_id===null:(int)$row->supersedes_id===(int)$rows[$i-1]->id);
        }
        $expected=$expected && $checks[0]->status==='reference' && $checks[1]->status==='matched'
            && $checks[0]->sha256===$checks[1]->sha256
            && Storage::disk('local')->exists($filename)
            && hash_file('sha256',Storage::disk('local')->path($filename))===$checks[1]->sha256
            && (int)DB::table('games_files')->where('id',$file)->value('downloadcount')===0;
    }
    // Private disposable evidence is retained until runner teardown; never an uploaded artifact.
    exclusiveJson($auditPath,['verified'=>$expected,'sources'=>$rows->all(),'checks'=>$checks->all()]);
    DB::transaction(function () use ($game,$file,$rows) {
        // Reverse order satisfies the self-referencing supersession constraint.
        foreach ($rows->reverse() as $row) DB::table('archive_sources')->where('id',$row->id)->where('game_id',$game)->delete();
        DB::table('archive_file_checks')->where('gamefile_id',$file)->delete();
        DB::table('games_files')->where('id',$file)->where('game_id',$game)->delete();
    });
    requireProvenanceFixture(!Storage::disk('local')->exists($filename)||Storage::disk('local')->delete($filename),'Synthetic byte cleanup failed.');
    requireProvenanceFixture(!DB::table('archive_sources')->where('game_id',$game)->exists()
        && !DB::table('archive_file_checks')->where('gamefile_id',$file)->exists()
        && !DB::table('games_files')->where('id',$file)->exists()
        && !Storage::disk('local')->exists($filename),'Synthetic cleanup verification failed.');
    unlink($path);
    // The test-only game/account shells remain confined to the ephemeral runner DB.
    echo "Isolated provenance cleanup PASS: zero fixture sources, receipts, version or archive bytes remain; private audit retained.\n";
    requireProvenanceFixture($expected,'Expected three exact private records, seven real actions, immutable bytes and independent reviewers.');
    echo "Isolated provenance history PASS: 3 exact source records and 2 real fixity receipts verified before cleanup.\n";
} else {
    throw new RuntimeException('Expected setup or cleanup.');
}
