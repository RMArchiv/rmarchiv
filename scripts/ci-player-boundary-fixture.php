<?php

declare(strict_types=1);

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('RMARCHIV_TEST_ISOLATED') !== '1'
    || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable HTTPS CI only.');
}
require dirname(__DIR__).'/tests/bootstrap.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

function requireBoundary(bool $ok,string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
requireBoundary($app->environment('testing') && config('session.isolated')===true
    && !config('oidc.enabled') && config('database.default')==='mysql','Unsafe boundary environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $c=config('database.connections.'.$name);
    requireBoundary($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test'
        && $c['username']==='rmarchiv_test','Unsafe boundary database.');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-player-boundary.json';
$filename='games/RMArchiv-QA-TEST-player-boundary-452.zip';
$missing='games/RMArchiv-QA-TEST-player-boundary-452-missing.zip';
$title='RMArchiv-QA-TEST Player boundary 452';
$disk=Storage::disk('local');
$mode=$argv[1]??'';
function boundarySnapshot(array $files): string
{
    return hash('sha256',json_encode([
        DB::table('games_files')->whereIn('id',$files)->orderBy('id')->get()->all(),
        DB::table('player_indexjson')->whereIn('gamefile_id',$files)->orderBy('id')->get()->all(),
    ],JSON_THROW_ON_ERROR));
}
if ($mode==='setup') {
    requireBoundary(!file_exists($path) && !$disk->exists($filename) && !$disk->exists($missing)
        && !DB::table('games')->where('title',$title)->exists(),'Existing boundary fixture.');
    $resume=json_decode(file_get_contents(rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-resume-fixture.json'),true,512,JSON_THROW_ON_ERROR);
    $actor=\App\Models\User::findOrFail($resume['accounts']['member']['id']);
    $disk->makeDirectory('games');
    $temp=tempnam((string)getenv('RUNNER_TEMP'),'rm-boundary-');
    requireBoundary(is_string($temp),'Cannot allocate synthetic sparse file.');
    try {
        $handle=fopen($temp,'r+');
        requireBoundary(is_resource($handle),'Cannot open synthetic sparse file.');
        try {
            requireBoundary(ftruncate($handle,\App\Services\PlayerZipLimits::MAX_MEMBER_BYTES+1),'Cannot create synthetic large input.');
        } finally {fclose($handle);}
        $zip=new ZipArchive();
        requireBoundary($zip->open($disk->path($filename),ZipArchive::CREATE|ZipArchive::EXCL)===true,'Cannot create fixture ZIP.');
        try {
            foreach (['fixture/valid.bin'=>'synthetic safe player bytes','fixture/directory'=>'',
                'fixture/volume'=>'','fixture/link'=>'valid.bin','../outside'=>'inert synthetic bytes'] as $name=>$bytes) {
                requireBoundary($zip->addFromString($name,$bytes),'Cannot add synthetic member.');
            }
            requireBoundary($zip->setExternalAttributesName('fixture/directory',ZipArchive::OPSYS_DOS,0x10)
                && $zip->setExternalAttributesName('fixture/volume',ZipArchive::OPSYS_DOS,0x08)
                && $zip->setExternalAttributesName('fixture/link',ZipArchive::OPSYS_UNIX,0120777 << 16)
                && $zip->addFile($temp,'fixture/large.bin')
                && $zip->setCompressionName('fixture/large.bin',ZipArchive::CM_DEFLATE,1),'Cannot set fixture attributes.');
        } finally {
            requireBoundary($zip->close(),'Cannot finalize boundary ZIP.');
        }
    } finally {unlink($temp);}
    $f=DB::transaction(function () use ($actor,$disk,$filename,$missing,$title) {
        $entry=ArchiveFixtures::game($actor);
        DB::table('games')->where('id',$entry['game'])->update(['title'=>$title,'maker_id'=>2]);
        DB::table('games_files')->where('id',$entry['file'])->update(['filename'=>$filename,'filesize'=>$disk->size($filename)]);
        $base=(array)DB::table('games_files')->where('id',$entry['file'])->first();
        unset($base['id']);
        $absent=DB::table('games_files')->insertGetId(array_replace($base,['filename'=>$missing,'release_version'=>'RMArchiv-QA-TEST missing']));
        $ids=[];
        foreach (['valid'=>'fixture/valid.bin','directory'=>'fixture/directory','volume'=>'fixture/volume',
            'link'=>'fixture/link','traversal'=>'../outside','missing_member'=>'fixture/absent.bin','large'=>'fixture/large.bin'] as $key=>$name) {
            $ids[$key]=DB::table('player_indexjson')->insertGetId(['gamefile_id'=>$entry['file'],'key'=>$key,'value'=>$key,'filename'=>$name]);
        }
        $ids['missing_archive']=DB::table('player_indexjson')->insertGetId(['gamefile_id'=>$absent,'key'=>'missing','value'=>'missing','filename'=>'fixture/valid.bin']);
        return ['game'=>$entry['game'],'file'=>$entry['file'],'absent'=>$absent,'ids'=>$ids];
    });
    $f['snapshot']=boundarySnapshot([$f['file'],$f['absent']]);
    $f['archive']=hash_file('sha256',$disk->path($filename));
    $f['valid']=hash('sha256','synthetic safe player bytes');
    $old=umask(0077);
    try {
        $fp=fopen($path,'xb');
        requireBoundary(is_resource($fp),'Cannot create boundary manifest.');
        $json=json_encode($f,JSON_THROW_ON_ERROR);
        requireBoundary(fwrite($fp,$json)===strlen($json)&&fflush($fp),'Cannot write boundary manifest.');
        fclose($fp);
    } finally {umask($old);}
    echo "Isolated player boundary fixture ready.\n";
} elseif ($mode==='cleanup') {
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $files=[(int)$f['file'],(int)$f['absent']];
    requireBoundary(count(array_unique($files))===2 && DB::table('games')->where('id',$f['game'])->where('title',$title)->exists(),'Boundary identity mismatch.');
    foreach ([$filename,$missing] as $i=>$name) requireBoundary(DB::table('games_files')->where('id',$files[$i])->where('game_id',$f['game'])->where('filename',$name)->exists(),'Boundary version identity mismatch.');
    $unchanged=hash_equals($f['snapshot'],boundarySnapshot($files))
        && hash_equals($f['archive'],(string)hash_file('sha256',$disk->path($filename))) && !$disk->exists($missing);
    DB::transaction(function () use ($files,$f) {
        DB::table('player_indexjson')->whereIn('gamefile_id',$files)->delete();
        DB::table('games_files')->whereIn('id',$files)->where('game_id',$f['game'])->delete();
    });
    requireBoundary($disk->delete($filename) && !$disk->exists($filename)
        && !DB::table('games_files')->whereIn('id',$files)->exists()
        && !DB::table('player_indexjson')->whereIn('gamefile_id',$files)->exists(),'Boundary cleanup failed.');
    unlink($path);
    requireBoundary($unchanged,'Boundary fixture mutated during reads.');
    echo "Player boundary original/index snapshot unchanged and exact fixture cleanup PASS.\n";
} else {
    throw new RuntimeException('Expected setup or cleanup.');
}
