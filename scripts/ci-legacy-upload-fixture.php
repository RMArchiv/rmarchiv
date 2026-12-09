<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('APP_URL')!=='http://127.0.0.1:8001'
    || getenv('DB_HOST')!=='127.0.0.1' || getenv('DB_TEST_HOST')!=='127.0.0.1') {
    throw new RuntimeException('Disposable direct loopback CI only.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

function legacyFixtureCheck(bool $ok): void {
    if (!$ok) throw new RuntimeException('Legacy upload fixture state mismatch.');
}
legacyFixtureCheck($app->environment('testing') && config('session.isolated')===false
    && config('session.secure')===false && config('session.domain')===null
    && config('database.default')==='mysql' && !config('oidc.enabled'));
foreach (['mysql','tracker','testing'] as $name) {
    $c=config('database.connections.'.$name);
    legacyFixtureCheck($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test' && $c['username']==='rmarchiv_test');
}
$names=['ci-legacy-upload-owner','ci-legacy-upload-other'];
$permission=DB::table('user_permissions')->where('name','create-games')->value('id');
legacyFixtureCheck($permission!==null);
$disk=Storage::disk('legacy_uploads');
$mode=$argv[1]??'';
if ($mode==='setup') {
    legacyFixtureCheck(!DB::table('users')->whereIn('name',$names)->exists());
    DB::transaction(function () use ($names,$permission,$disk) {
        foreach ($names as $name) {
            $account=ArchiveFixtures::account($name);
            $path=$disk->path('users/'.$account->id);
            legacyFixtureCheck(!file_exists($path) && !is_link($path));
            DB::table('permission_user')->insert(['user_id'=>$account->id,'user_type'=>User::class,'permission_id'=>$permission]);
        }
    });
    echo "Isolated legacy upload accounts ready.\n";
} elseif ($mode==='cleanup') {
    $ids=[];
    foreach ($names as $name) {
        $account=DB::table('users')->where('name',$name)->get(['id','name','email']);
        legacyFixtureCheck($account->count()===1 && $account[0]->name===$name
            && $account[0]->email===$name.'@example.invalid');
        $id=(int)$account[0]->id;
        $path=$disk->path('users/'.$id);
        // HTTP deletion must have removed the jobs, not an out-of-band purge.
        legacyFixtureCheck(!file_exists($path) && !is_link($path));
        $ids[]=$id;
    }
    DB::transaction(function () use ($ids,$names) {
        foreach (['permission_user','user_role_user','user_settings','sessions','user_online'] as $table) {
            DB::table($table)->whereIn('user_id',$ids)->delete();
        }
        legacyFixtureCheck(DB::table('users')->whereIn('id',$ids)->whereIn('name',$names)->delete()===2);
    });
    echo "Legacy upload HTTP cleanup and exact disposable account cleanup PASS.\n";
} else {
    throw new RuntimeException('Expected setup or cleanup.');
}
