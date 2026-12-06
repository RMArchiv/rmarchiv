<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Game;
use App\Models\User;
use App\Services\HistoricalQaInventory as Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Exact historical identities, entirely original synthetic contents. */
final class HistoricalQaFixtures
{
    public static function seed(User $owner, bool $bytes = false): array
    {
        $base=ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$base['game'])->update(['title'=>'FrowFixture','release_date'=>'2001-01-01']);
        $game=(array)DB::table('games')->where('id',$base['game'])->first();
        $file=(array)DB::table('games_files')->where('id',$base['file'])->first();
        $demo=DB::table('games_files_types')->insertGetId(['title'=>'Demo','short'=>'demo']);
        foreach (Inventory::GAMES as $id=>$title) {
            DB::table('games')->insert(array_replace($game,['id'=>$id,'title'=>$title.' (synthetic)','internal_qa'=>0,
                'voteup'=>$id===3794?1:0,'votedown'=>$id===3795?1:0,'comments'=>$id===3794?2:0]));
        }
        foreach (Inventory::DEVELOPERS as $id=>$name) {
            DB::table('developer')->insert(['id'=>$id,'name'=>$name.' (synthetic)','short'=>'','website_url'=>'','user_id'=>$owner->id,'internal_qa'=>0]);
            DB::table('games_developer')->insert(['id'=>$id===2579?4606:4607,'game_id'=>3794,'developer_id'=>$id,'user_id'=>$owner->id]);
        }
        $publicDeveloper=DB::table('developer')->insertGetId(['name'=>'MoonForgeFixture','short'=>'','website_url'=>'','user_id'=>$owner->id]);
        DB::table('games_developer')->insert(['game_id'=>$base['game'],'developer_id'=>$publicDeveloper,'user_id'=>$owner->id]);
        $publicRelated=ArchiveFixtures::game($owner);
        DB::table('games')->where('id',$publicRelated['game'])->update(['title'=>'EverwaterFixture','maker_id'=>$game['maker_id']]);
        $storage=Storage::disk('local');
        $hashes=[];
        foreach ([5116=>'old',5117=>'recommended',5118=>'demo',5119=>'missing',5120=>'forbidden'] as $id=>$name) {
            $path='games/RMArchiv-QA-TEST-historical-ci-'.$name.'.zip';
            $zip=ArchiveFixtures::zipBytes('Original synthetic '.$name);
            if ($bytes && $name!=='missing') {
                if ($storage->exists($path)) throw new \RuntimeException('Historical CI path already exists.');
                $storage->put($path,$zip);
            }
            $hashes[$id]=hash('sha256',$zip);
            DB::table('games_files')->insert(array_replace($file,['id'=>$id,'game_id'=>3794,'filename'=>$path,'filesize'=>strlen($zip),
                'release_version'=>$name,'release_year'=>$name==='old'?2019:2020,'release_type'=>$name==='demo'?$demo:1,
                'forbidden'=>(int)($name==='forbidden'),'reason'=>$name==='forbidden'?'Synthetic restriction':null]));
        }
        if ($bytes) {
            $publicPath='games/RMArchiv-QA-TEST-historical-ci-public.zip';
            if ($storage->exists($publicPath)) throw new \RuntimeException('Public CI path already exists.');
            $zip=ArchiveFixtures::zipBytes('Public synthetic bytes');
            $storage->put($publicPath,$zip);
            DB::table('games_files')->where('id',$base['file'])->update(['filename'=>$publicPath,'filesize'=>strlen($zip)]);
        }
        foreach ([18673=>[3794,1],18674=>[3794,2],18675=>[$base['game'],1]] as $id=>[$parent,$slot]) {
            $path='screenshots/RMArchiv-QA-TEST-historical-ci-'.$id.'.png';
            if ($bytes) {
                if ($storage->exists($path)) throw new \RuntimeException('Screenshot CI path already exists.');
                [$width,$height]=$id===18673?[320,240]:[1280,720];
                $image=imagecreatetruecolor($width,$height);
                imagefilledrectangle($image,0,0,$width-1,$height-1,imagecolorallocate($image,60,90,120));
                ob_start();
                imagepng($image);
                $png=ob_get_clean();
                imagedestroy($image);
                $storage->put($path,$png);
            }
            DB::table('screenshots')->insert(['id'=>$id,'game_id'=>$parent,'user_id'=>$owner->id,'screenshot_id'=>$slot,'filename'=>$path,'created_at'=>now(),'updated_at'=>now()]);
        }
        foreach ([966=>[3794,'Historical synthetic discussion',1,0],967=>[3794,'Second synthetic discussion',0,0],968=>[3795,'',0,1]] as $id=>[$parent,$body,$up,$down]) {
            DB::table('comments')->insert(['id'=>$id,'user_id'=>$owner->id,'content_id'=>$parent,'content_type'=>'game',
                'comment_md'=>$body,'comment_html'=>'','vote_up'=>$up,'vote_down'=>$down,'deleted'=>0,'delete_reason'=>'','created_at'=>now(),'updated_at'=>now()]);
        }
        DB::table('game_aliases')->insert(['id'=>1,'game_id'=>3794,'name'=>'HistoricalGameAliasFixture','published_at'=>null,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('developer_aliases')->insert(['id'=>1,'developer_id'=>2579,'name'=>'HistoricalTeamAliasFixture','published_at'=>null,'created_at'=>now(),'updated_at'=>now()]);
        foreach (['game'=>[3794,'HistoricalGameAliasFixture'],'developer'=>[2579,'HistoricalTeamAliasFixture']] as $kind=>[$parent,$name]) {
            foreach (['create','publish','edit','publish','revoke'] as $i=>$action) {
                DB::table('alias_audit')->insert(['id'=>($kind==='game'?1:6)+$i,'kind'=>$kind,'parent_id'=>$parent,'alias_id'=>1,
                    'actor_id'=>$owner->id,'action'=>$action,'name'=>$name,'source_note'=>'Original synthetic evidence','created_at'=>now()]);
            }
        }
        DB::table('user_game_states')->insert(['id'=>1,'user_id'=>$owner->id,'game_id'=>3795,'status'=>'playing','favorite'=>1,
            'note'=>'Historical private note fixture','created_at'=>now(),'updated_at'=>now()]);
        DB::table('user_lists')->insert(['id'=>15,'user_id'=>$owner->id,'title'=>'RMArchiv-QA-TEST-589 COLLECTION (synthetic)',
            'desc_md'=>'Original synthetic collection description','desc_html'=>'Original synthetic collection description','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
        foreach ([1438=>3794,1439=>3795] as $id=>$parent) {
            DB::table('user_list_items')->insert(['id'=>$id,'list_id'=>15,'user_id'=>$owner->id,'content_type'=>'game','content_id'=>$parent,
                'position'=>$id,'created_at'=>now(),'updated_at'=>now()]);
        }
        foreach ([3381=>'[RMArchiv-QA TEST DEV] Historical synthetic shout',3382=>'Ordinary historical public shout'] as $id=>$body) {
            DB::table('shoutbox')->insert(['id'=>$id,'user_id'=>$owner->id,'shout_md'=>$body,'shout_html'=>$body,'created_at'=>now()]);
        }
        foreach ([7727,7728] as $id) DB::table('activity_log')->insert(['id'=>$id,'subject_type'=>Game::class,'subject_id'=>3794,
            'description'=>'updated','causer_type'=>User::class,'causer_id'=>$owner->id,'properties'=>'{}','created_at'=>now(),'updated_at'=>now()]);
        foreach (range(22599,22603) as $id) DB::table('revisions')->insert(['id'=>$id,'revisionable_type'=>Game::class,'revisionable_id'=>3794,
            'user_id'=>$owner->id,'key'=>'title','old_value'=>'Synthetic old title','new_value'=>'Synthetic new title','created_at'=>now(),'updated_at'=>now()]);
        foreach (array_merge(range(274756,274760),range(353145,353148)) as $i=>$id) {
            DB::table('user_download_log')->insert(['id'=>$id,'user_id'=>$owner->id,'gamefile_id'=>Inventory::FILES[$i%5],'created_at'=>now()]);
        }
        return ['publicGame'=>$base['game'],'publicFile'=>$base['file'],'publicRelated'=>$publicRelated['game'],'publicDeveloper'=>$publicDeveloper,
            'publicMaker'=>(int)$game['maker_id'],'publicLanguage'=>(int)$game['lang_id'],'hashes'=>$hashes];
    }
}
