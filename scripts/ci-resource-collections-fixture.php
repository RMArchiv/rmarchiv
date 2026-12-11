<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('APP_URL')!=='http://127.0.0.1:8002' || getenv('DB_HOST')!=='127.0.0.1'
    || getenv('DB_TEST_HOST')!=='127.0.0.1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable direct loopback CI only.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\ResourceCollections;
use App\Services\ResourceCollectionSchema;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Resource collection fixture state mismatch.');
}
$service=app(ResourceCollections::class);
check($app->environment('testing') && config('database.default')==='mysql'
    && config('session.secure')===false && config('session.domain')===null
    && !config('oidc.enabled') && $service->enabled() && !app(\App\Services\ResourceFavorites::class)->enabled());
foreach (['mysql','tracker','testing'] as $name) {
    $c=config('database.connections.'.$name);
    check($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test' && $c['username']==='rmarchiv_test');
}
function preserved(int $id): string {
    $rows=DB::table(ResourceCollectionSchema::COLLECTIONS)->where('id',$id)->get();
    $items=DB::table(ResourceCollectionSchema::ITEMS)->where('collection_id',$id)->orderBy('id')->get();
    return hash('sha256',json_encode([$rows,$items],JSON_THROW_ON_ERROR));
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-resource-collections.json';
$names=array_map(fn($i)=>'ci-resource-collections-'. $i,range(1,9));
$owner='ci-resource-collections-owner';
if (($argv[1]??'')==='setup') {
    check(!file_exists($path) && !DB::table('users')->whereIn('name',[...$names,$owner])->exists());
    $f=DB::transaction(function () use ($names,$owner,$service) {
        $actors=[];
        foreach ($names as $name) $actors[]=(int)ArchiveFixtures::account($name)->id;
        $b=ArchiveFixtures::account($owner,'owner');
        DB::table('user_settings')->whereIn('user_id',[...$actors,$b->id])->update(['language'=>'']);
        $ids=[];
        foreach (['A','B'] as $suffix) {
            $ids[]=DB::table('resources')->insertGetId([
                'type'=>'gfx','cat'=>'tiles','user_id'=>$b->id,'title'=>'CI Resource collection '.$suffix,
                'desc_md'=>'','desc_html'=>'','content_type'=>'url',
                'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $collection=$service->create($b,'CI foreign private collection',0);
        $service->replaceItem($b,$collection,$ids[1],true,0);
        return ['actors'=>$actors,'owner'=>(int)$b->id,'resources'=>$ids,'foreign'=>(string)$collection,
            'preserved'=>preserved($collection)];
    });
    $old=umask(0077);
    try {
        $fp=fopen($path,'xb');
        check(is_resource($fp));
        $bytes=json_encode($f,JSON_THROW_ON_ERROR);
        check(fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp));
        fclose($fp);
    } finally {umask($old);}
    echo "Isolated resource collection browser fixture ready.\n";
} elseif (($argv[1]??'')==='verify') {
    $f=json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    check(count($f['actors'])===9 && !DB::table(ResourceCollectionSchema::COLLECTIONS)->whereIn('user_id',$f['actors'])->exists()
        && DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$f['owner'])->count()===1
        && hash_equals($f['preserved'],preserved((int)$f['foreign']))
        && DB::table('resources')->whereIn('id',$f['resources'])->count()===2
        && !DB::table(ResourceCollectionSchema::ITEMS)->whereNotIn('collection_id',DB::table(ResourceCollectionSchema::COLLECTIONS)->select('id'))->exists());
    unlink($path);
    echo "Native collection journeys and exact preserved foreign account rows PASS.\n";
} else throw new RuntimeException('Expected setup or verify.');
