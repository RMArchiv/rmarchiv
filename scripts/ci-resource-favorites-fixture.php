<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('APP_URL')!=='http://127.0.0.1:8001' || getenv('DB_HOST')!=='127.0.0.1'
    || getenv('DB_TEST_HOST')!=='127.0.0.1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable direct loopback CI only.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Resource favorites fixture state mismatch.');
}
check($app->environment('testing') && config('database.default')==='mysql'
    && config('session.secure')===false && config('session.domain')===null
    && !config('oidc.enabled') && app(\App\Services\ResourceFavorites::class)->enabled());
foreach (['mysql','tracker','testing'] as $name) {
    $c=config('database.connections.'.$name);
    check($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test' && $c['username']==='rmarchiv_test');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-resource-favorites.json';
$names=['ci-resource-favorites-a','ci-resource-favorites-b'];
if (($argv[1]??'')==='setup') {
    check(!file_exists($path) && !DB::table('users')->whereIn('name',$names)->exists());
    $f=DB::transaction(function () use ($names) {
        $a=ArchiveFixtures::account($names[0]);
        $b=ArchiveFixtures::account($names[1],'owner');
        DB::table('user_settings')->whereIn('user_id',[$a->id,$b->id])->update(['language'=>'']);
        $ids=[];
        foreach ([$a,$b] as $i=>$actor) {
            $ids[]=DB::table('resources')->insertGetId([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$actor->id,'title'=>'CI Resource favorite '.($i?'B':'A'),
                'desc_md'=>'','desc_html'=>'','content_type'=>'url',
                'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        app(\App\Services\ResourceFavorites::class)->add($b,$ids[1],0);
        return ['accounts'=>[(int)$a->id,(int)$b->id],'resources'=>$ids];
    });
    $f['preserved']=hash('sha256',json_encode(DB::table('user_resource_favorites')->where('user_id',$f['accounts'][1])->get(),JSON_THROW_ON_ERROR));
    $old=umask(0077);
    try {
        $fp=fopen($path,'xb');
        check(is_resource($fp));
        $bytes=json_encode($f,JSON_THROW_ON_ERROR);
        check(fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp));
        fclose($fp);
    } finally {umask($old);}
    echo "Isolated resource favorite browser fixture ready.\n";
} elseif (($argv[1]??'')==='verify') {
    $f=json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    check(!DB::table('user_resource_favorites')->where('user_id',$f['accounts'][0])->exists()
        && hash_equals($f['preserved'],hash('sha256',json_encode(DB::table('user_resource_favorites')
            ->where('user_id',$f['accounts'][1])->get(),JSON_THROW_ON_ERROR))));
    unlink($path);
    echo "Native favorite journeys and independent preserved account rows PASS.\n";
} else throw new RuntimeException('Expected setup or verify.');
