<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS')!=='true'||getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    ||getenv('RMARCHIV_RESTORE_CI')!=='1'||getenv('APP_URL')!=='http://localhost'
    ||getenv('DB_HOST')!=='127.0.0.1'||getenv('DB_TEST_HOST')!=='127.0.0.1'
    ||!getenv('RUNNER_TEMP')) throw new RuntimeException('Disposable CI only.');

$app=require dirname(__DIR__).'/bootstrap/app.php';
// The legacy application hard-codes database sessions and has no mail.default.
// Use the same isolated configuration as the PHPUnit base class, only after
// the disposable CI/environment guard above. Never change deployed config.
$app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app): void {
    $app['config']->set([
        'app.debug'=>false,'session.driver'=>'array','session.domain'=>null,
        'cache.default'=>'array','mail.default'=>'array',
        'mail.mailers.array'=>['transport'=>'array'],
        'nightwatch.enabled'=>false,'debugbar.enabled'=>false,'oidc.enabled'=>false,
    ]);
});
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's console exception renderer can return exit status zero in a
// standalone PHP entrypoint. Fail explicitly without exposing row values.
set_exception_handler(static function (\Throwable $error): void {
    fwrite(STDERR,'Restore fixture failed at '.basename($error->getFile()).':'.$error->getLine()."\n");
    exit(1);
});

use App\Services\DatabaseErasureJournal;
use App\Services\DatabaseJournalSnapshot;
use App\Services\PrivacyDatabaseInventory;
use App\Services\ResourceFavoriteSchema;
use App\Services\ResourceCollectionSchema;
use Illuminate\Support\Facades\Artisan;
use App\Support\JournalRestoreContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\DatabaseJournalFixture as Fixture;

Fixture::check($app->environment('testing')&&config('database.default')==='mysql'
    &&config('session.driver')==='array'&&config('cache.default')==='array'
    &&config('mail.default')==='array'&&!config('oidc.enabled')
    &&config('playtime.community_public_enabled')===false
    &&config('playtime.community_aggregation_enabled')===false);
foreach (['mysql','tracker','testing'] as $name) {
    $db=config('database.connections.'.$name);
    Fixture::check($db['host']==='127.0.0.1'&&$db['database']==='rmarchiv_test'&&$db['username']==='rmarchiv_test');
}
$root=realpath((string)getenv('RUNNER_TEMP')).'/rm-db-journal-restore';
$journal=app(DatabaseErasureJournal::class);
$snapshot=app(DatabaseJournalSnapshot::class);
$mode=$argv[1]??'';

function writeEvidence(string $path,array $value): void
{
    $old=umask(0077);
    try {$fp=fopen($path,'xb');} finally {umask($old);}
    Fixture::check(is_resource($fp));
    $bytes=json_encode($value,JSON_THROW_ON_ERROR);
    try {Fixture::check(fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp)&&fsync($fp));}
    finally {fclose($fp);}
}
function inventory(?array $expected=null): array
{
    $db=DB::connection('mysql');
    $names=$db->select('SELECT TABLE_NAME AS table_name FROM information_schema.TABLES WHERE TABLE_SCHEMA=?',[$db->getDatabaseName()]);
    $names=array_map(fn($row)=>(string)$row->table_name,$names);
    sort($names,SORT_STRING);
    $pin=$expected['table_list_sha256']??hash('sha256',implode("\n",$names)."\n");
    $db->statement('SET TRANSACTION READ ONLY');
    return $db->transaction(fn()=>$expected===null
        ? app(PrivacyDatabaseInventory::class)->capture($db,$pin)
        : app(PrivacyDatabaseInventory::class)->verify($db,$pin,$expected['inventory_sha256']));
}
function rejected(callable $fn): void
{
    try {$fn();} catch (RuntimeException $error) {return;}
    throw new RuntimeException('Invalid journal evidence accepted.');
}
function migrateFavorites(): void
{
    Fixture::check(!ResourceFavoriteSchema::available(DB::connection()));
    Fixture::check(Artisan::call('migrate',['--force'=>true,'--path'=>'database/migrations/'.ResourceFavoriteSchema::MIGRATION.'.php'])===0);
    Fixture::check(ResourceFavoriteSchema::available(DB::connection()) && !DB::table(ResourceFavoriteSchema::TABLE)->exists());
}
function dropEmptyFavorites(): void
{
    Fixture::check(ResourceFavoriteSchema::available(DB::connection()) && !DB::table(ResourceFavoriteSchema::TABLE)->exists());
    DB::connection()->getSchemaBuilder()->drop(ResourceFavoriteSchema::TABLE);
    Fixture::check(DB::table('migrations')->where('migration',ResourceFavoriteSchema::MIGRATION)->delete()===1);
    Fixture::check(!ResourceFavoriteSchema::available(DB::connection()));
}
function migrateCollections(): void
{
    Fixture::check(!ResourceCollectionSchema::available(DB::connection()));
    Fixture::check(Artisan::call('migrate',['--force'=>true,'--path'=>'database/migrations/'.ResourceCollectionSchema::MIGRATION.'.php'])===0);
    Fixture::check(ResourceCollectionSchema::available(DB::connection())
        && !DB::table(ResourceCollectionSchema::COLLECTIONS)->exists() && !DB::table(ResourceCollectionSchema::ITEMS)->exists());
}
function dropEmptyCollections(): void
{
    Fixture::check(ResourceCollectionSchema::available(DB::connection())
        && !DB::table(ResourceCollectionSchema::COLLECTIONS)->exists() && !DB::table(ResourceCollectionSchema::ITEMS)->exists());
    $schema=DB::connection()->getSchemaBuilder();
    $schema->drop(ResourceCollectionSchema::ITEMS);
    $schema->drop(ResourceCollectionSchema::COLLECTIONS);
    Fixture::check(DB::table('migrations')->where('migration',ResourceCollectionSchema::MIGRATION)->delete()===1);
    Fixture::check(!ResourceCollectionSchema::available(DB::connection()));
}
if ($mode==='pre-collections-schema') {
    Fixture::check(!DB::table('users')->exists() && !is_dir($root));
    Fixture::check(ResourceFavoriteSchema::available(DB::connection()) && ResourceCollectionSchema::available(DB::connection())
        && !DB::table(ResourceCollectionSchema::COLLECTIONS)->exists() && !DB::table(ResourceCollectionSchema::ITEMS)->exists());
    $schema=DB::connection()->getSchemaBuilder();
    $schema->drop(ResourceCollectionSchema::ITEMS);
    rejected(fn()=>ResourceCollectionSchema::available(DB::connection()));
    $schema->drop(ResourceCollectionSchema::COLLECTIONS);
    rejected(fn()=>ResourceCollectionSchema::available(DB::connection()));
    $schema->create(ResourceCollectionSchema::COLLECTIONS,function(\Illuminate\Database\Schema\Blueprint $table){
        $table->engine='InnoDB';
        $table->id();
    });
    $schema->create(ResourceCollectionSchema::ITEMS,function(\Illuminate\Database\Schema\Blueprint $table){
        $table->engine='MyISAM';
        $table->id();
    });
    Fixture::check(DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())
        ->where('TABLE_NAME',ResourceCollectionSchema::ITEMS)->value('ENGINE')==='MyISAM');
    rejected(fn()=>ResourceCollectionSchema::available(DB::connection()));
    $schema->drop(ResourceCollectionSchema::ITEMS);
    $schema->drop(ResourceCollectionSchema::COLLECTIONS);
    Fixture::check(DB::table('migrations')->where('migration',ResourceCollectionSchema::MIGRATION)->delete()===1);
    Fixture::check(!ResourceCollectionSchema::available(DB::connection()));
    echo "Empty disposable pre-collections schema ready, partial and nontransactional tables rejected PASS.\n";
} elseif ($mode==='legacy-schema') {
    Fixture::check(!DB::table('users')->exists() && !is_dir($root));
    // Deliberately break an EMPTY migrated table, only in disposable CI.
    Fixture::check(ResourceFavoriteSchema::available(DB::connection()) && !DB::table(ResourceFavoriteSchema::TABLE)->exists());
    $schema=DB::connection()->getSchemaBuilder();
    $schema->drop(ResourceFavoriteSchema::TABLE);
    rejected(fn()=>ResourceFavoriteSchema::available(DB::connection()));
    $schema->create(ResourceFavoriteSchema::TABLE,function(\Illuminate\Database\Schema\Blueprint $table){
        $table->engine='MyISAM';
        $table->id();
    });
    Fixture::check(DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())
        ->where('TABLE_NAME',ResourceFavoriteSchema::TABLE)->value('ENGINE')==='MyISAM');
    rejected(fn()=>ResourceFavoriteSchema::available(DB::connection()));
    $schema->drop(ResourceFavoriteSchema::TABLE);
    Fixture::check(DB::table('migrations')->where('migration',ResourceFavoriteSchema::MIGRATION)->delete()===1);
    Fixture::check(!ResourceFavoriteSchema::available(DB::connection()));
    echo "Empty disposable pre-favorites schema ready, missing and nontransactional tables rejected PASS.\n";
} elseif (in_array($mode,['prepare','legacy-prepare','pre-collections-prepare'],true)) {
    $ids=Fixture::createAccounts('ci-db-journal-');
    $context=JournalRestoreContext::ci($root.'/storage');
    Fixture::prepare($context,$root,$ids,$mode==='legacy-prepare',$mode==='pre-collections-prepare',$mode==='prepare');
    writeEvidence($root.'/older-inventory.json',inventory());
    echo match($mode) {
        'prepare'=>"Same-DB journal nonempty older backup fixture ready.\n",
        'legacy-prepare'=>"Pre-favorites SQL backup fixture ready.\n",
        'pre-collections-prepare'=>"Pre-collections SQL backup fixture ready.\n",
    };
} elseif ($mode==='pre-collections-migrate-source') {
    $context=JournalRestoreContext::ci($root.'/storage');
    $older=json_decode(file_get_contents($root.'/older-inventory.json'),true,8,JSON_THROW_ON_ERROR);
    Fixture::check(inventory($older)===$older);
    $actor=\App\Models\User::where('name','ci-db-journal-erased')->firstOrFail();
    config(['library.enabled'=>true,'playtime.enabled'=>true]);
    $records=collect(iterator_to_array(app(\App\Services\P04Privacy::class)->records($actor),false));
    Fixture::check($records->where('kind','resource_collection')->isEmpty()
        && $records->where('kind','resource_collection_item')->isEmpty()
        && $records->where('kind','resource_favorite')->count()===1 && $records->where('kind','library')->count()===1);
    migrateCollections();
    Fixture::seedPostBackupCollections($context,$root);
    echo "Actual collections migration on source and two post-backup synthetic collections ready PASS.\n";
} elseif ($mode==='pre-collections-drop-source') {
    $context=JournalRestoreContext::ci($root.'/storage');
    Fixture::check(is_file($root.'/independent-head.json') && $journal->head($journal->snapshot())['sequence']===5);
    dropEmptyCollections();
    echo "Empty post-erasure collection tables removed before pre-schema restore PASS.\n";
} elseif ($mode==='pre-collections-migrate-restored') {
    $context=JournalRestoreContext::ci($root.'/storage');
    Fixture::check($journal->head($journal->snapshot())['sequence']===5);
    Fixture::verify($context,$root);
    migrateCollections();
    Fixture::verify($context,$root);
    $actor=\App\Models\User::where('name','ci-db-journal-erased')->firstOrFail();
    $preserved=\App\Models\User::where('name','ci-db-journal-preserved')->firstOrFail();
    foreach ([$actor,$preserved] as $user) {
        $records=collect(iterator_to_array(app(\App\Services\P04Privacy::class)->records($user),false));
        Fixture::check($records->where('kind','resource_collection')->isEmpty() && $records->where('kind','resource_collection_item')->isEmpty());
    }
    config(['resource_library.collections_enabled'=>true]);
    $collections=app(\App\Services\ResourceCollections::class);
    foreach ([0,1,2,3] as $generation) {
        try {
            $collections->create($actor,'Stale synthetic collection',$generation);
            throw new RuntimeException('Stale collection write accepted after migration.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            Fixture::check($error->getStatusCode()===409);
        }
    }
    Fixture::check(!DB::table(ResourceCollectionSchema::COLLECTIONS)->exists() && !DB::table(ResourceCollectionSchema::ITEMS)->exists());
    echo "Replayed pre-collection restore migrated without resurrecting erased collections, foreign history preserved PASS.\n";
} elseif ($mode==='legacy-migrate-source') {
    $context=JournalRestoreContext::ci($root.'/storage');
    $older=json_decode(file_get_contents($root.'/older-inventory.json'),true,8,JSON_THROW_ON_ERROR);
    Fixture::check(inventory($older)===$older);
    // On the pre-migration source a normal export must remain complete for
    // existing P04 data without pretending the not-yet-created table exists.
    $actor=\App\Models\User::where('name','ci-db-journal-erased')->firstOrFail();
    config(['library.enabled'=>true,'playtime.enabled'=>true]);
    $records=collect(iterator_to_array(app(\App\Services\P04Privacy::class)->records($actor),false));
    Fixture::check($records->where('kind','resource_favorite')->isEmpty() && $records->where('kind','library')->count()===1);
    migrateFavorites();
    Fixture::seedPostBackupFavorites($context,$root);
    echo "Actual favorites migration on source and two post-backup synthetic favorites ready PASS.\n";
} elseif ($mode==='legacy-drop-source') {
    $context=JournalRestoreContext::ci($root.'/storage');
    Fixture::check(is_file($root.'/independent-head.json') && $journal->head($journal->snapshot())['sequence']===5);
    // An import cannot remove a table absent from the older dump. Remove only
    // the already-erased empty synthetic table before the older SQL import.
    dropEmptyFavorites();
    echo "Empty post-erasure table removed before pre-schema restore PASS.\n";
} elseif ($mode==='legacy-migrate-restored') {
    $context=JournalRestoreContext::ci($root.'/storage');
    Fixture::check($journal->head($journal->snapshot())['sequence']===5);
    Fixture::verify($context,$root);
    migrateFavorites();
    Fixture::verify($context,$root);
    $actor=\App\Models\User::where('name','ci-db-journal-erased')->firstOrFail();
    $records=collect(iterator_to_array(app(\App\Services\P04Privacy::class)->records($actor),false));
    Fixture::check($records->where('kind','resource_favorite')->isEmpty() && !DB::table(ResourceFavoriteSchema::TABLE)->exists());
    $resource=DB::table('resources')->where('title','Synthetic restore favorite')->sole(['id']);
    config(['resource_library.enabled'=>true]); // only this disposable CLI process
    $favorites=app(\App\Services\ResourceFavorites::class);
    foreach ([0,1,2,3] as $generation) {
        try {
            $favorites->add($actor,(int)$resource->id,$generation);
            throw new RuntimeException('Stale favorite write accepted after migration.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            Fixture::check($error->getStatusCode()===409);
        }
    }
    Fixture::check(!DB::table(ResourceFavoriteSchema::TABLE)->exists());
    echo "Replayed pre-schema restore migrated without resurrecting erased favorites, foreign history preserved PASS.\n";
} elseif ($mode==='erase') {
    $context=JournalRestoreContext::ci($root.'/storage');
    Fixture::erase($context,$root);
    $pin=$snapshot->capture($root.'/current');
    Fixture::check($pin['head']['sequence']===count(Fixture::expectedScopes($root)));
    writeEvidence($root.'/independent-head.json',$pin);
    echo "Actual playtime, P04, attachment and physical-account erasure journal committed; current encrypted journal retained separately.\n";
} elseif ($mode==='reconcile') {
    $context=JournalRestoreContext::ci($root.'/storage');
    $older=json_decode(file_get_contents($root.'/older-inventory.json'),true,8,JSON_THROW_ON_ERROR);
    $pin=json_decode(file_get_contents($root.'/independent-head.json'),true,8,JSON_THROW_ON_ERROR);
    Fixture::check(inventory($older)===$older&&$journal->head($journal->snapshot())['sequence']===1);
    $head=$pin['head'];
    $latest=$snapshot->read($root.'/current',$pin['snapshot_sha256'],$head['sequence'],$head['digest'],false);
    rejected(fn()=>$snapshot->read($root.'/current',str_repeat('f',64),$head['sequence'],$head['digest'],false));
    rejected(fn()=>$snapshot->read($root.'/current',$pin['snapshot_sha256'],1,$latest[1]['digest'],false));
    rejected(fn()=>$journal->plan([$journal->newGenesis()],$latest,$head['sequence'],$head['digest']));
    $tampered=$latest;$tampered[2]['generation']++;
    rejected(fn()=>$journal->reapply($context,$tampered,$head['sequence'],$head['digest']));
    rejected(fn()=>$journal->reapply($context,array_slice($latest,0,2),$head['sequence'],$head['digest']));
    Fixture::check(inventory($older)===$older);
    foreach ([ResourceFavoriteSchema::class,ResourceCollectionSchema::class] as $schema) {
        if (!$schema::available(DB::connection())) continue;
        // Missing ledger must fail before even the first playtime event, not
        // only when the following P04 erasure tries to read resource data.
        $entry=DB::table('migrations')->where('migration',$schema::MIGRATION)->sole(['id']);
        DB::table('migrations')->where('id',$entry->id)->update(['migration'=>$schema::MIGRATION.'-fixture-mismatch']);
        try {
            rejected(fn()=>$journal->reapply($context,$latest,$head['sequence'],$head['digest']));
        } finally {
            DB::table('migrations')->where('id',$entry->id)->update(['migration'=>$schema::MIGRATION]);
        }
        Fixture::check(inventory($older)===$older);
    }
    if (app(\App\Services\LostGamePrivacy::class)->available(DB::connection())) {
        $migration='2026_12_12_070000_create_lost_game_file_guards';
        $entry=DB::table('migrations')->where('migration',$migration)->sole(['id']);
        DB::table('migrations')->where('id',$entry->id)->update(['migration'=>$migration.'-fixture-mismatch']);
        try {
            rejected(fn()=>$journal->reapply($context,$latest,$head['sequence'],$head['digest']));
        } finally {
            DB::table('migrations')->where('id',$entry->id)->update(['migration'=>$migration]);
        }
        Fixture::check(inventory($older)===$older);
    }
    $retention=array_values(array_filter($latest,fn($row)=>\App\Services\LostGameRetentionEvidence::handles($row['scope'])));
    if ($retention!==[]) {
        $target=$retention[0];
        $hint=DB::table('lost_game_recovery_hints')->where('id',$target['account_ref'])->sole(['retention_nonce']);
        DB::table('lost_game_recovery_hints')->where('id',$target['account_ref'])->update(['retention_nonce'=>(string)\Illuminate\Support\Str::uuid()]);
        try {
            rejected(fn()=>$journal->reapply($context,$latest,$head['sequence'],$head['digest']));
        } finally {
            DB::table('lost_game_recovery_hints')->where('id',$target['account_ref'])->update(['retention_nonce'=>$hint->retention_nonce]);
        }
        Fixture::check(inventory($older)===$older);
    }
    $receipt=$journal->reapply($context,$latest,$head['sequence'],$head['digest']);
    $expected=['journal_events'=>4+count($retention),'playtime'=>1,'p04'=>2,'accounts'=>1,'absent'=>0,'promotion_authorized'=>false];
    if ($retention!==[]) $expected['retention']=count($retention);
    Fixture::check($receipt===$expected);
    Fixture::verify($context,$root);
    Fixture::check($journal->snapshot()===$latest);
    rejected(fn()=>$journal->reapply($context,$latest,$head['sequence'],$head['digest']));
    Fixture::verify($context,$root);
    echo "Actual older DB and storage restored, exact current same-DB journal suffix reapplied, removed account absent, foreign history and files preserved, stale/tampered/unrelated/repeated evidence rejected PASS.\n";
} else throw new RuntimeException('Unsupported journal fixture phase.');
