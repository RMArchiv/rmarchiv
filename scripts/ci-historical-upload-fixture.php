<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use Tests\Support\HistoricalArchiveFixtures;

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('RMARCHIV_TEST_ISOLATED') !== '1'
    || getenv('APP_URL') !== 'http://127.0.0.1:8001' || getenv('DB_HOST') !== '127.0.0.1'
    || getenv('DB_TEST_HOST') !== '127.0.0.1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable direct HTTP CI only.');
}
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function uploadCheck(bool $valid): void {
    if (!$valid) throw new RuntimeException('Isolated historical upload fixture mismatch.');
}
uploadCheck($app->environment('testing') && config('database.default') === 'mysql'
    && config('session.isolated') === false && config('session.secure') === false
    && config('session.domain') === null && !config('oidc.enabled'));
foreach (['mysql','tracker','testing'] as $name) {
    $c = config('database.connections.'.$name);
    uploadCheck($c['host'] === '127.0.0.1' && $c['database'] === 'rmarchiv_test' && $c['username'] === 'rmarchiv_test');
}
$path = getenv('RUNNER_TEMP').'/rm-historical-upload.json';
$proof = getenv('RUNNER_TEMP').'/rm-historical-upload-proof.json';
$disk = Storage::disk('staged_uploads');
$roles = ['game','resource','bad-game','bad-resource','limits'];
$prefix = 'ci-qa-test-469-';
$title = 'RMArchiv-QA-TEST historical upload 469';
$mode = $argv[1] ?? '';
if ($mode === 'setup') {
    uploadCheck(!file_exists($path) && !file_exists($proof) && !DB::table('games')->where('title',$title)->exists());
    uploadCheck(array_values(array_diff($disk->allFiles(),['.staging.lock'])) === []);
    $ids = [];
    $permission = DB::table('user_permissions')->where('name','create-games')->value('id');
    uploadCheck($permission !== null);
    foreach ($roles as $role) {
        uploadCheck(!DB::table('users')->where('name',$prefix.$role)->exists());
        $u = ArchiveFixtures::account($prefix.$role);
        $ids[$role] = (int)$u->id;
        DB::table('permission_user')->insert(['user_id'=>$u->id,'user_type'=>\App\Models\User::class,'permission_id'=>$permission]);
    }
    $entry = ArchiveFixtures::game(\App\Models\User::findOrFail($ids['game']));
    DB::table('games')->where('id',$entry['game'])->update(['title'=>$title]);
    $original = DB::table('games_files')->where('id',$entry['file'])->sole();
    $archives = array_map(fn ($a) => ['name'=>$a[0],'ext'=>$a[1],'bytes'=>base64_encode($a[2])], HistoricalArchiveFixtures::archives());
    $gameRow = DB::table('games')->where('id',$entry['game'])->sole();
    $f = ['ids'=>$ids,'game'=>$entry['game'],'original'=>$original,'archives'=>$archives,
        'lookups'=>['maker'=>$gameRow->maker_id,'language'=>$gameRow->lang_id,'license'=>$gameRow->license_id],
        'resourceLimit'=>\App\Services\StagedUpload::MAX_RESOURCE_BYTES,
        'gameLimit'=>\App\Services\StagedUpload::MAX_GAME_BYTES,
        'resourceCount'=>DB::table('resources')->count()];
    uploadCheck(file_put_contents($path,json_encode($f,JSON_THROW_ON_ERROR),LOCK_EX) !== false);
    echo "Historical upload disposable QA accounts and marked game ready.\n";
} elseif ($mode === 'verify') {
    $f = json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $p = json_decode(file_get_contents($proof),true,512,JSON_THROW_ON_ERROR);
    uploadCheck(DB::table('games')->where('id',$f['game'])->where('title',$title)->exists());
    uploadCheck(DB::table('games_files')->where('game_id',$f['game'])->count() === 1);
    uploadCheck((array)DB::table('games_files')->where('id',$f['original']['id'])->sole() === $f['original']);
    uploadCheck(DB::table('resources')->count() === $f['resourceCount']);
    $expected = [];
    foreach (['game','resource'] as $role) {
        foreach ($f['archives'] as $a) {
            $bytes = base64_decode($a['bytes'],true);
            $expected[$role.'-'.$a['name']] = [$role,$role === 'game' ? 'games/'.$f['game'] : 'resources',$a['ext'],strlen($bytes),hash('sha256',$bytes)];
        }
    }
    // Boundary payload: genuine gzip member followed by zero padding.
    $gzip = base64_decode($f['archives'][4]['bytes'],true);
    foreach (['resource-exact'=>['resources',$f['resourceLimit']], 'game-above-resource'=>['games/'.$f['game'],$f['resourceLimit']+1]] as $key=>[$scope,$size]) {
        $hash = hash_init('sha256');
        hash_update($hash,$gzip);
        $zeros = str_repeat("\0",1048576);
        for ($left=$size-strlen($gzip);$left>0;$left-=min($left,strlen($zeros))) {
            hash_update($hash,substr($zeros,0,min($left,strlen($zeros))));
        }
        $expected[$key] = ['limits',$scope,'gz',$size,hash_final($hash)];
    }
    uploadCheck(count($p) === count($expected) && count(array_diff_key($expected,$p)) === 0);
    $files = [];
    foreach ($expected as $key=>[$role,$scope,$ext,$size,$hash]) {
        $uuid = $p[$key];
        uploadCheck(is_string($uuid) && \Illuminate\Support\Str::isUuid($uuid) && strtolower($uuid)===$uuid);
        $relative = $f['ids'][$role].'/'.$scope.'/'.$uuid.'/file.'.$ext;
        $actual = $disk->path($relative);
        $stat = @lstat($actual);
        uploadCheck(is_array($stat) && ($stat['mode'] & 0170000)===0100000 && $stat['nlink']===1
            && realpath($actual)===$actual && $stat['size']===$size && hash_file('sha256',$actual)===$hash);
        uploadCheck(!in_array($relative,$files,true));
        $files[]=$relative;
    }
    $actual = array_values(array_diff($disk->allFiles(),['.staging.lock']));
    sort($actual); sort($files);
    uploadCheck($actual===$files);
    // Exact synthetic staged paths only; no retention command or broad deletion.
    foreach ($files as $relative) uploadCheck($disk->delete($relative));
    foreach ($roles as $role) {
        $id = $f['ids'][$role];
        uploadCheck(DB::table('users')->where('id',$id)->where('name',$prefix.$role)
            ->where('email',$prefix.$role.'@example.invalid')->exists());
        if ($disk->directoryExists((string)$id)) {
            uploadCheck($disk->allFiles((string)$id)===[]);
            uploadCheck($disk->deleteDirectory((string)$id));
        }
    }
    uploadCheck(array_values(array_diff($disk->allFiles(),['.staging.lock']))===[]);
    // No publication took place. Remove only the exact marked QA game,
    // its fixture-owned lookup records and the five dedicated accounts.
    DB::transaction(function () use ($f,$title,$roles,$prefix) {
        uploadCheck(DB::table('games_files')->where('id',$f['original']['id'])->where('game_id',$f['game'])->delete()===1);
        uploadCheck(DB::table('games')->where('id',$f['game'])->where('title',$title)->where('user_id',$f['ids']['game'])->delete()===1);
        uploadCheck(DB::table('makers')->where('id',$f['lookups']['maker'])->where('user_id',$f['ids']['game'])->where('title','Fixture Maker')->delete()===1);
        uploadCheck(DB::table('languages')->where('id',$f['lookups']['language'])->where('name','English')->where('short','en')->delete()===1);
        uploadCheck(DB::table('licenses')->where('id',$f['lookups']['license'])->where('title','Fixture')->delete()===1);
        $ids=array_values($f['ids']);
        foreach (['permission_user','user_role_user','user_settings','sessions','user_online'] as $table) {
            DB::table($table)->whereIn('user_id',$ids)->delete();
        }
        foreach ($roles as $role) {
            uploadCheck(DB::table('users')->where('id',$f['ids'][$role])->where('name',$prefix.$role)
                ->where('email',$prefix.$role.'@example.invalid')->delete()===1);
        }
    });
    unlink($path); unlink($proof);
    echo "Historical upload HTTP exact staging sizes and SHA-256, no unintended files or publication, exact staged and account cleanup PASS.\n";
} else {
    throw new RuntimeException('Expected setup or verify.');
}
