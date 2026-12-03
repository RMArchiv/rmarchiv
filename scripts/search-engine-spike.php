<?php
// Disposable synthetic corpus only. No Laravel bootstrap, deployment config or database.
declare(strict_types=1);
require '/spike-vendor/autoload.php';
use TeamTNT\TNTSearch\TNTSearch;
if (getenv('RMARCHIV_SEARCH_SPIKE') !== 'synthetic-only') exit(2);
$base='http://meili:7700';
$key='synthetic-spike-key-not-for-deployment';
function request(string $method,string $path,?array $data=null,bool $authenticated=true): array {
    global $base,$key;
    $ch=curl_init($base.$path);
    $headers=['Content-Type: application/json'];
    if($authenticated)$headers[]='Authorization: Bearer '.$key;
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT_MS=>10000,CURLOPT_PROXY=>'']);
    if($data!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    $body=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if($body===false)throw new RuntimeException('meili unavailable');
    if ($body === '') return [$code, []];
    return [$code,json_decode($body,true,flags:JSON_THROW_ON_ERROR)];
}
function ok(string $method,string $path,?array $data=null): array {
    [$status,$body]=request($method,$path,$data);
    if($status<200||$status>=300)throw new RuntimeException('Meili '.$status.' '.($body['code']??'unknown'));
    return $body;
}
function task(array $response): void {
    $id=$response['taskUid'];
    $start=microtime(true);
    do {
        $r=ok('GET','/tasks/'.$id);
        if($r['status']==='succeeded')return;
        if(in_array($r['status'],['failed','canceled'],true))throw new RuntimeException('Meili task '.($r['error']['code']??$r['status']));
        usleep(50000);
    }while(microtime(true)-$start<60);
    throw new RuntimeException('Meili task timeout');
}
function ms(callable $fn): float {$t=hrtime(true);$fn();return round((hrtime(true)-$t)/1e6,2);}
function summary(array $v):array {sort($v);return ['p50_ms'=>$v[(int)floor((count($v)-1)*0.5)],'p95_ms'=>$v[(int)ceil(count($v)*0.95)-1],'max_ms'=>max($v)];}
$source='/tmp/source.sqlite';
$pdo=new PDO('sqlite:'.$source);
$pdo->exec('CREATE TABLE docs (id INTEGER PRIMARY KEY, title TEXT, aliases TEXT, description TEXT, category TEXT, visible INTEGER)');
$insert=$pdo->prepare('INSERT INTO docs VALUES(?,?,?,?,?,?)');
$docs=[];
$add=function($id,$title,$aliases,$description,$category,$visible=1)use(&$docs,$insert){
    $docs[]=compact('id','title','aliases','description','category','visible');
    $insert->execute([$id,$title,$aliases,$description,$category,$visible]);
};
$pdo->beginTransaction();
$add(1,'Wolkenreich','Übermorgen','Historische Reise durch die Wolken','games');
$add(2,'Wolkenreich geheim','','Synthetische NSFW Fixture','games',0);
$add(3,'Sternenstudio','Mondschmiede','Entwicklerteam','developers');
$add(4,'Kristallfliesen','','Ressourcen für Spiele','resources');
$add(5,'Werkstattgespräch','','Forum Entwicklung','forum');
$add(6,'Kronenstadt','','Historische Beschreibung','games');
$add(7,'100%_Spiel','','Zeichen','games');
$add(8,'Final Fantasy','','Abenteuer','games');
$add(9,'Wolkenreich Entwurf','','Nicht öffentlich','games',0);
$nouns=['Archiv','Stern','Kristall','Wald','Berg','Tal','König','Schwert','Wasser','Feuer','Licht','Dunkel','Wüste','Reise','Chronik','Abenteuer'];
$adjs=['silber','golden','alt','neu','geheim','still','fern','hell','grün','blau','rot','ewig','verloren','seltsam','klein','groß'];
$id=10;
foreach(['games'=>3705,'developers'=>2579,'resources'=>9,'forum'=>108] as $cat=>$count){
    $existing=count(array_filter($docs,fn($d)=>$d['category']===$cat));
    for($i=$existing;$i<$count;$i++,$id++){
        $title=$adjs[$i%16].' '.$nouns[intdiv($i,16)%16].' '.str_pad((string)$i,4,'0',STR_PAD_LEFT);
        $description=implode(' ',array_map(fn($n)=>$nouns[($i+$n*7)%16],range(1,$cat==='forum'?40:16)));
        $add($id,$title,$i%20===0?'Alias '.$i:'',$description,$cat,$i%29===0?0:1);
    }
}
$pdo->commit();
$public=array_values(array_filter($docs,fn($d)=>$d['visible']===1));
$queries=[
 ['Wolkenreich','games',1],['Wolkenreih','games',1],['Wolkkenreich','games',1],['Wolkenreicx','games',1],['Wolkenriech','games',1],
 ['Wolken','games',1],['Übermorgen','games',1],['Übermrogen','games',1],['Sternenstudoi','developers',3],
 ['Mondschmeide','developers',3],['Kristallfliesne','resources',4],['Werkstattgesprcäh','forum',5],
 ['Kronenstadt','games',6],['100%_Spiel','games',7],['Final Fantasy','games',8],['Qzxvqpmlkjhg','games',null],
];
$live=array_column($public,null,'id');
$revalidate=fn($ids,$cat)=>array_values(array_filter(array_map('intval',$ids),fn($id)=>isset($live[$id])&&$live[$id]['category']===$cat));
$tnt=new TNTSearch;
$tnt->loadConfig(['driver'=>'sqlite','database'=>$source,'storage'=>'/tmp/']);
$build=ms(function()use($tnt){$index=$tnt->createIndex('initial.index',true);$index->query('SELECT id,title,aliases,description FROM docs WHERE visible=1');$index->run();});
$tnt->selectIndex('initial.index');
$tnt->fuzziness(true);$tnt->asYouType(true);$tnt->setFuzzyPrefixLength(2);$tnt->setFuzzyDistance(2);$tnt->setFuzzyMaxExpansions(50);
$tntTimes=[];$tntQuality=[];
foreach($queries as [$q,$cat,$expect]){
    $ids=[];
    for($i=0;$i<5;$i++)$tntTimes[]=ms(function()use($tnt,$q,$cat,$revalidate,&$ids){$ids=array_slice($revalidate($tnt->search($q,100)['ids'],$cat),0,8);});
    $tntQuality[]=['query'=>$q,'expected'=>$expect,'found'=>$expect===null?$ids===[]:in_array($expect,$ids,true),'first'=>$ids[0]??null];
}
$freshTnt=static function()use($source){$engine=new TNTSearch;$engine->loadConfig(['driver'=>'sqlite','database'=>$source,'storage'=>'/tmp/']);return $engine;};
$tntRebuild=ms(function()use($freshTnt){$writer=$freshTnt();$i=$writer->createIndex('rebuilt.index',true);$i->query('SELECT id,title,aliases,description FROM docs WHERE visible=1');$i->run();});
$reader=$freshTnt();
$reader->selectIndex('rebuilt.index');
$tntRebuilt=in_array(1,array_map('intval',$reader->search('Wolkenreich',8)['ids']),true);
$tntMissing=false;try{$tnt->selectIndex('absent.index');}catch(Throwable){$tntMissing=true;}
$tntPeak=memory_get_peak_usage(true);
$version=ok('GET','/version');
[$denied]=request('POST','/indexes/spike/search',['q'=>'Wolkenreich'],false);
$settings=['searchableAttributes'=>['title','aliases','description'],'displayedAttributes'=>['id'],'filterableAttributes'=>['category','visible']];
$meiliBuild=ms(function()use($settings,$public){
    task(ok('POST','/indexes',['uid'=>'spike','primaryKey'=>'id']));
    task(ok('PATCH','/indexes/spike/settings',$settings));
    task(ok('POST','/indexes/spike/documents',$public));
});
$meiliTimes=[];$meiliQuality=[];
foreach($queries as [$q,$cat,$expect]){
    $ids=[];
    for($i=0;$i<5;$i++)$meiliTimes[]=ms(function()use($q,$cat,$revalidate,&$ids){
        $r=ok('POST','/indexes/spike/search',['q'=>$q,'filter'=>'category = '.$cat.' AND visible = 1','limit'=>8,'attributesToRetrieve'=>['id']]);
        $ids=$revalidate(array_column($r['hits'],'id'),$cat);
    });
    $meiliQuality[]=['query'=>$q,'expected'=>$expect,'found'=>$expect===null?$ids===[]:in_array($expect,$ids,true),'first'=>$ids[0]??null];
}
$meiliRebuild=ms(function()use($settings,$public){
    task(ok('POST','/indexes',['uid'=>'spike_rebuild','primaryKey'=>'id']));
    task(ok('PATCH','/indexes/spike_rebuild/settings',$settings));
    task(ok('POST','/indexes/spike_rebuild/documents?primaryKey=id',$public));
    task(ok('POST','/swap-indexes',[['indexes'=>['spike','spike_rebuild']]]));
});
$rebuilt=ok('POST','/indexes/spike/search',['q'=>'Wolkenreich','filter'=>'category = games AND visible = 1','limit'=>8]);
$staleIds=array_column($rebuilt['hits'],'id');
unset($live[1]); // Simulate authoritative DB revocation after index build.
$staleRejected=!in_array(1,array_filter($staleIds,fn($id)=>isset($live[$id])),true);
echo json_encode([
 'docs'=>count($docs),'public_docs'=>count($public),'queries'=>count($queries),'repetitions'=>5,
 'tnt'=>['build_ms'=>$build,'rebuild_ms'=>$tntRebuild,'index_bytes'=>filesize('/tmp/initial.index'),'php_peak_bytes'=>$tntPeak,'search'=>summary($tntTimes),'quality'=>$tntQuality,'rebuild_ok'=>$tntRebuilt,'missing_index_rejected'=>$tntMissing],
 'meili'=>['version'=>$version['pkgVersion'],'build_ms'=>$meiliBuild,'rebuild_swap_ms'=>$meiliRebuild,'search'=>summary($meiliTimes),'quality'=>$meiliQuality,'rebuild_ok'=>in_array(1,$staleIds,true),'unauthenticated_status'=>$denied,'stale_id_rejected_by_authoritative_fixture'=>$staleRejected,'stats'=>ok('GET','/stats')],
],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
