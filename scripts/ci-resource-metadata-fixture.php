<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('APP_URL')!=='http://127.0.0.1:8003' || getenv('DB_HOST')!=='127.0.0.1'
    || getenv('DB_TEST_HOST')!=='127.0.0.1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable direct loopback CI only.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\HistoricalMediaBindings;
use App\Services\ResourceMetadataProjection;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Resource metadata browser fixture state mismatch.');
}
check($app->environment('testing') && config('database.default')==='mysql'
    && config('resource_metadata.read_enabled')===true && config('resource_metadata.write_enabled')===false
    && ResourceMetadataProjection::enabled() && HistoricalMediaBindings::isolatedTest()
    && config('session.secure')===false && config('session.domain')===null
    && !config('oidc.enabled') && !app(\App\Services\ResourceFavorites::class)->enabled()
    && !app(\App\Services\ResourceCollections::class)->enabled());
foreach (['mysql','tracker','testing'] as $name) {
    $c=config('database.connections.'.$name);
    check($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test' && $c['username']==='rmarchiv_test');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-resource-metadata.json';
$category='ci-metadata-filter-browser';
$ownerName='ci-resource-metadata-owner';
if (($argv[1]??'')==='setup') {
    check(!file_exists($path) && !DB::table('users')->where('name',$ownerName)->exists()
        && !DB::table('resources')->where('cat',$category)->exists()
        && DB::table('makers')->whereNull('deleted_at')->count()<=250);
    $fixture=DB::transaction(function () use ($category,$ownerName) {
        $owner=ArchiveFixtures::account($ownerName,'owner');
        $reviewer=ArchiveFixtures::account('ci-resource-metadata-reviewer','admin');
        DB::table('user_settings')->where('user_id',$owner->id)->update(['language'=>'']);
        $maker=DB::table('makers')->whereNull('deleted_at')->orderBy('id')->value('id');
        if ($maker===null) {
            $maker=DB::table('makers')->insertGetId([
                'title'=>'CI Resource metadata browser maker','short'=>'','website_url'=>'',
                'user_id'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $resources=[];
        for($i=1;$i<=40;$i++) {
            $resources[]=[
                'type'=>'gfx','cat'=>$category,'user_id'=>$owner->id,
                'title'=>sprintf('CI metadata browser resource %02d',$i),
                'desc_md'=>'Unverified legacy metadata','desc_html'=>'',
                'content_type'=>'url','content_path'=>'https://example.invalid/fixture',
                'created_at'=>'2026-01-01 00:00:00','updated_at'=>'2026-01-01 00:00:00',
            ];
        }
        DB::table('resources')->insert($resources);
        $ids=DB::table('resources')->where('cat',$category)->orderBy('title')->pluck('id')->map(fn($id)=>(int)$id)->all();
        check(count($ids)===40);
        $stamp=now();
        $base=[
            'source_label'=>'PRIVATE_BROWSER_SOURCE','source_url'=>'https://example.invalid/private-source',
            'evidence'=>'PRIVATE_BROWSER_EVIDENCE','recorded_by'=>$owner->id,'reviewed_by'=>$reviewer->id,'published_by'=>$reviewer->id,
            'status'=>'accepted','reviewed_at'=>now()->subMinute(),'published_at'=>$stamp,'publication_verified_at'=>$stamp,
            'revision'=>1,'created_at'=>now(),'updated_at'=>now(),
        ];
        $claims=[];
        for($i=0;$i<10;$i++) $claims[]=$base+[
            'resource_id'=>$ids[$i],'kind'=>'license','maker_id'=>null,'label'=>'CI Browser License',
        ];
        for($i=10;$i<20;$i++) $claims[]=$base+[
            'resource_id'=>$ids[$i],'kind'=>'creator','maker_id'=>null,'label'=>'CI Browser Creator',
        ];
        for($i=20;$i<30;$i++) $claims[]=$base+[
            'resource_id'=>$ids[$i],'kind'=>'maker','maker_id'=>(int)$maker,'label'=>null,
        ];
        DB::table('resource_metadata_claims')->insert($claims);
        $claimIds=DB::table('resource_metadata_claims')->whereIn('resource_id',$ids)->orderBy('id')->pluck('id')->map(fn($id)=>(int)$id)->all();
        return [
            'category'=>$category,'owner'=>(int)$owner->id,'maker'=>(int)$maker,
            'resources'=>$ids,'license'=>array_slice($ids,0,10),
            'creator'=>array_slice($ids,10,10),'maker_resources'=>array_slice($ids,20,10),
            'unknown'=>array_slice($ids,10,30),'claims'=>$claimIds,
        ];
    });
    $fixture['resource_digest']=hash('sha256',json_encode(DB::table('resources')->whereIn('id',$fixture['resources'])->orderBy('id')->get(),JSON_THROW_ON_ERROR));
    $fixture['claim_digest']=hash('sha256',json_encode(DB::table('resource_metadata_claims')->whereIn('id',$fixture['claims'])->orderBy('id')->get(),JSON_THROW_ON_ERROR));
    $fixture['maker_digest']=hash('sha256',json_encode(DB::table('makers')->where('id',$fixture['maker'])->first(),JSON_THROW_ON_ERROR));
    $old=umask(0077);
    try {
        $fp=fopen($path,'xb');
        check(is_resource($fp));
        $bytes=json_encode($fixture,JSON_THROW_ON_ERROR);
        check(fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp));
        fclose($fp);
    } finally {umask($old);}
    echo "Isolated resource metadata browser fixture ready.\n";
} elseif (($argv[1]??'')==='verify') {
    $f=json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    check(count($f['resources'])===40 && count($f['claims'])===30
        && DB::table('resources')->where('cat',$f['category'])->count()===40
        && DB::table('resources')->whereIn('id',$f['resources'])->count()===40
        && DB::table('resource_metadata_claims')->whereIn('resource_id',$f['resources'])->count()===30
        && DB::table('resource_metadata_claims')->whereIn('id',$f['claims'])->count()===30
        && hash_equals($f['resource_digest'],hash('sha256',json_encode(DB::table('resources')->whereIn('id',$f['resources'])->orderBy('id')->get(),JSON_THROW_ON_ERROR)))
        && hash_equals($f['claim_digest'],hash('sha256',json_encode(DB::table('resource_metadata_claims')->whereIn('id',$f['claims'])->orderBy('id')->get(),JSON_THROW_ON_ERROR)))
        && hash_equals($f['maker_digest'],hash('sha256',json_encode(DB::table('makers')->where('id',$f['maker'])->first(),JSON_THROW_ON_ERROR))));
    unlink($path);
    echo "Metadata browser read-only fixture digest and row counts PASS.\n";
} else throw new RuntimeException('Expected setup or verify.');
