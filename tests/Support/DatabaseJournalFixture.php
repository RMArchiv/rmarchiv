<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Services\CollectionMetadata;
use App\Services\CommunityPlaytimeConsent;
use App\Services\ContentAttachments;
use App\Services\DatabaseErasureJournal;
use App\Services\IsolatedAccountErasure;
use App\Services\ManualPlaytime;
use App\Services\P04Privacy;
use App\Services\PersonalLibrary;
use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use App\Services\ResourceFavoriteSchema;
use App\Services\ResourceCollectionSchema;
use App\Services\ResourceMetadataActorPrivacy;
use App\Support\DevRestoreRehearsalTarget;
use App\Support\JournalRestoreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Shared actual SQL/physical DEV restore fixture; only synthetic accounts. */
final class DatabaseJournalFixture
{
    private const KEY='00000000-0000-4000-8000-000000000732';

    public static function check(bool $ok): void
    {
        if (!$ok) throw new RuntimeException('Unexpected database-journal fixture state.');
    }

    public static function createAccounts(string $prefix): array
    {
        self::check(preg_match('/\A(?:ci-db-journal-|rmarchiv-restore-[a-f0-9]{12}-)\z/',$prefix)===1
            && !DB::table('users')->exists());
        $ids=[];
        foreach (['catalog','erased','preserved','deleted'] as $role) {
            $ids[$role]=(int)ArchiveFixtures::account($prefix.$role,$role==='preserved'?'admin':'member')->id;
        }
        ksort($ids);
        return $ids;
    }

    private static function configure(JournalRestoreContext $context): void
    {
        $context->configureStorage();
        config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
    }

    private static function file(string $directory): string
    {
        return DevRestoreRehearsalTarget::privateDirectory($directory).'/db-journal-fixture.json';
    }

    private static function read(string $directory): array
    {
        $path=self::file($directory);
        $s=@lstat($path);
        self::check($s!==false&&($s['mode']&0170000)===0100000&&($s['mode']&0777)===0600
            &&$s['uid']===posix_geteuid()&&$s['nlink']===1&&$s['size']>0&&$s['size']<16384);
        return json_decode((string)file_get_contents($path),true,8,JSON_THROW_ON_ERROR);
    }

    private static function write(string $directory,array $data): void
    {
        $path=self::file($directory);
        $old=umask(0077);
        try {$fp=@fopen($path,'xb');} finally {umask($old);}
        self::check(is_resource($fp));
        $bytes=json_encode($data,JSON_THROW_ON_ERROR);
        try {self::check(fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp)&&fsync($fp));}
        finally {fclose($fp);}
    }

    private static function ownerDigest(int $id,string $name): string
    {
        $rows=[];
        foreach (['users','user_settings','user_game_states','games_savegames','user_lists','user_list_items',
            'revisions','content_attachments','user_manual_playtimes','play_sessions','user_resource_favorites'] as $table) {
            if ($table===ResourceFavoriteSchema::TABLE && !ResourceFavoriteSchema::available(DB::connection())) {
                $rows[$table]=[];
                continue;
            }
            $data=DB::table($table)->where($table==='users'?'id':'user_id',$id)
                ->orderBy($table==='content_attachments'?'filename':'id')->get()->map(fn($row)=>(array)$row)->all();
            if ($table==='play_sessions') {
                foreach ($data as &$row) unset($row['state'],$row['updated_at']);
                unset($row);
            }
            $rows[$table]=$data;
        }
        foreach (['board_threads_tracker'=>'id','board_read_states'=>'thread_id','board_read_posts'=>'post_id','board_post_reactions'=>'post_id','board_thread_subscriptions'=>'thread_id'] as $table=>$order) {
            $rows[$table]=DB::table($table)->where('user_id',$id)->orderBy($order)->get()->map(fn($row)=>(array)$row)->all();
        }
        $rows['resource_collections']=[];
        $rows['resource_collection_items']=[];
        if (ResourceCollectionSchema::available(DB::connection())) {
            $owned=DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$id);
            $rows['resource_collections']=(clone $owned)->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
            $rows['resource_collection_items']=DB::table(ResourceCollectionSchema::ITEMS)->whereIn('collection_id',$owned->select('id'))
                ->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
        }
        $rows['credits']=DB::table('play_session_credits')->whereIn('session_id',
            DB::table('play_sessions')->where('user_id',$id)->select('id'))
            ->orderBy('session_id')->orderBy('sequence')->get()->map(fn($row)=>(array)$row)->all();
        $rows['file_sha256']=hash('sha256',Storage::disk(ContentAttachments::DISK)->get('images/'.$name));
        return hash('sha256',serialize($rows));
    }

    public static function prepare(JournalRestoreContext $context,string $directory,array $ids,bool $preFavorites=false,bool $preCollections=false,bool $withRetention=false): array
    {
        self::configure($context);
        self::check(ResourceFavoriteSchema::available(DB::connection())===!$preFavorites);
        self::check(!file_exists(self::file($directory)));
        $journal=app(DatabaseErasureJournal::class);
        self::check($journal->head($journal->snapshot())['sequence']===0);
        // An older backup must contain a real non-empty prefix, not merely a newly
        // initialized table. This empty erasure is followed by legitimate new data.
        $erased=User::findOrFail($ids['erased']);
        self::check(app(PlaytimePrivacy::class)->erase($erased,0)===1);
        $game=ArchiveFixtures::game(User::findOrFail($ids['catalog']));
        $resource=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$ids['catalog'],'title'=>'Synthetic restore favorite',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url',
            'content_path'=>'https://example.invalid/fixture','created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('users')->where('id',$ids['catalog'])->update(['banned_at'=>now()]);
        DB::table('user_settings')->where('user_id',$ids['catalog'])->update(['is_banned'=>1]);
        // The real SQL restore must reproduce pseudonymized actor attribution while
        // retaining an ordinary scoped-erasure actor's private review history.
        $metadata=[];
        $privacy=app(ResourceMetadataActorPrivacy::class);
        if ($privacy->available(DB::connection())) {
            $stamp=now()->toDateTimeString();
            foreach (['deleted','erased'] as $role) {
                $id=DB::table('resource_metadata_claims')->insertGetId([
                    'resource_id'=>$resource,'kind'=>$role==='deleted'?'license':'creator','label'=>'Synthetic reviewed '.$role,
                    'source_label'=>'Private synthetic source','evidence'=>'Private synthetic evidence',
                    'recorded_by'=>$ids[$role],'reviewed_by'=>$ids['preserved'],'published_by'=>$ids['preserved'],
                    'status'=>'accepted','reviewed_at'=>now()->subMinute(),'published_at'=>$stamp,
                    'publication_verified_at'=>$stamp,'created_at'=>$stamp,'updated_at'=>$stamp,
                ]);
                $expected=(array)DB::table('resource_metadata_claims')->find($id);
                if ($role==='deleted') {
                    $expected['recorded_by']=null;
                    $expected['recorded_by_pseudonym']=$privacy->pseudonym($ids[$role]);
                }
                $metadata[]=['id'=>$id,'digest'=>hash('sha256',serialize($expected))];
            }
        }
        $register=LostRegisterJournalFixture::seed($ids,(int)$game['game']);
        self::check(!$withRetention || $register!==[]);
        $retention=$withRetention ? LostRetentionJournalFixture::seed($ids) : [];
        $files=[];
        $resourceCollections=[];
        self::check(ResourceCollectionSchema::available(DB::connection())===!$preCollections);
        $forum=ArchiveFixtures::forumThread(User::findOrFail($ids['catalog']),3,now()->toDateTimeString());
        Carbon::setTestNow(now('UTC')->startOfSecond());
        try {
            foreach (['erased','preserved','deleted'] as $i=>$role) {
                $actor=User::findOrFail($ids[$role]);
                $generation=$role==='erased'?1:0;
                \App\Support\BoardUnread::markPage($actor->id,$forum['thread'],[$forum['posts'][$i]]);
                DB::table('board_post_reactions')->insert(['user_id'=>$actor->id,'post_id'=>$forum['posts'][$i],'created_at'=>now()]);
                DB::table('board_thread_subscriptions')->insert(['user_id'=>$actor->id,'thread_id'=>$forum['thread'],'created_at'=>now()]);
                // Synthetic data on the fenced restore target only, with the feature disabled.
                if (!$preFavorites) DB::table(ResourceFavoriteSchema::TABLE)->insert(['user_id'=>$actor->id,'resource_id'=>$resource,'created_at'=>now()]);
                if (!$preCollections) $resourceCollections[$role]=self::seedCollection($actor->id,$resource,$role);
                app(PersonalLibrary::class)->save($actor,$game['game'],['status'=>'playing','favorite'=>true,'note'=>'synthetic-'.$role]);
                $list=app(CollectionMetadata::class)->create($actor,['title'=>'synthetic-'.$role,'desc'=>'Fixture','visibility'=>'private']);
                $name=sprintf('00000000-0000-4000-8000-%012d.png',732+$i);
                $files[$role]=$name;
                self::check(Storage::disk(ContentAttachments::DISK)->put('images/'.$name,'synthetic-bytes-'.$role));
                DB::table('content_attachments')->insert(['filename'=>$name,'user_id'=>$actor->id,'context'=>'list',
                    'list_id'=>$list->id,'bound_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
                ArchiveFixtures::savegame($actor,$game['file']);
                app(ManualPlaytime::class)->replace($actor,$game['game'],['seconds'=>111*($i+1),'revision'=>0],$generation);
                $consent=app(CommunityPlaytimeConsent::class);
                $current=$consent->get($actor);
                $consent->replace($actor,true,$current['revision'],CommunityPlaytimeConsent::POLICY_VERSION,$generation);
                $sessions=app(PlaySessions::class);
                $sessions->start($actor,$game['game'],$game['file'],self::KEY,$generation);
                Carbon::setTestNow(now('UTC')->addSeconds(15));
                self::check($sessions->event($actor,self::KEY,1,'heartbeat',$generation,$game['file'])['seconds']===15);
            }
        } finally {Carbon::setTestNow();}
        $head=$journal->head($journal->snapshot());
        self::check($head['sequence']===1&&DB::table('play_session_credits')->count()===3);
        self::write($directory,['ids'=>$ids,'game'=>$game,'resource'=>$resource,'favorites_at_backup'=>!$preFavorites,'collections_at_backup'=>!$preCollections,'resource_collections'=>$resourceCollections,'files'=>$files,'baseline'=>$head,
            'metadata'=>$metadata,'lost_register'=>$register,'lost_retention'=>$retention,'preserved'=>self::ownerDigest($ids['preserved'],$files['preserved']),
            'catalog_ban'=>(string)DB::table('users')->where('id',$ids['catalog'])->value('banned_at')]);
        return ['accounts'=>4,'baseline_sequence'=>1,'sessions'=>3,'attachments'=>3,'promotion_authorized'=>false];
    }

    private static function verifyErased(array $f,bool $source=false): void
    {
        $hasFavorites=ResourceFavoriteSchema::available(DB::connection());
        $favoritesAtBackup=$f['favorites_at_backup']??true;
        self::check(!$favoritesAtBackup || $hasFavorites);
        $hasCollections=ResourceCollectionSchema::available(DB::connection());
        $collectionsAtBackup=$f['collections_at_backup']??true;
        self::check(!$collectionsAtBackup || $hasCollections);
        foreach (['erased','deleted'] as $role) {
            $id=$f['ids'][$role];
            foreach (['user_game_states','games_savegames','user_lists','user_list_items','content_attachments',
                'play_sessions','user_manual_playtimes','user_resource_favorites'] as $table) {
                if ($table===ResourceFavoriteSchema::TABLE && !$hasFavorites) continue;
                self::check(!DB::table($table)->where('user_id',$id)->exists());
            }
            if ($hasCollections) {
                self::check(!DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$id)->exists());
                if ($collectionsAtBackup) self::check(!DB::table(ResourceCollectionSchema::ITEMS)->where('collection_id',$f['resource_collections'][$role])->exists());
            }
            self::check(!Storage::disk(ContentAttachments::DISK)->exists('images/'.$f['files'][$role]));
        }
        foreach (['board_threads_tracker','board_read_states','board_read_posts','board_post_reactions','board_thread_subscriptions'] as $table) {
            self::check(!DB::table($table)->where('user_id',$f['ids']['deleted'])->exists());
            self::check(DB::table($table)->where('user_id',$f['ids']['erased'])->exists());
            self::check(DB::table($table)->where('user_id',$f['ids']['preserved'])->exists());
        }
        if ($hasCollections) {
            self::check(DB::table(ResourceCollectionSchema::COLLECTIONS)->count()===($collectionsAtBackup?1:0)
                && DB::table(ResourceCollectionSchema::ITEMS)->count()===($collectionsAtBackup?1:0));
            if ($collectionsAtBackup) self::check(DB::table(ResourceCollectionSchema::ITEMS)->where('collection_id',$f['resource_collections']['preserved'])->where('resource_id',$f['resource'])->exists());
        }
        if (isset($f['resource'])) self::check(DB::table('resources')->where('id',$f['resource'])->exists());
        if (!empty($f['metadata'])) {
            self::check(app(ResourceMetadataActorPrivacy::class)->available(DB::connection())
                && DB::table('resource_metadata_claims')->where('resource_id',$f['resource'])->count()===2);
            foreach ($f['metadata'] as $claim) {
                $row=DB::table('resource_metadata_claims')->find($claim['id']);
                self::check($row!==null && hash_equals($claim['digest'],hash('sha256',serialize((array)$row))));
            }
            app(ResourceMetadataActorPrivacy::class)->requireNoRawActor(DB::connection(),$f['ids']['deleted']);
        }
        $retention=$f['lost_retention']??[];
        LostRegisterJournalFixture::verify($f['lost_register']??[],$f['ids'],$retention!==[]);
        if ($retention!==[]) {
            LostRetentionJournalFixture::verify($retention,$source);
            self::check(DB::table('lost_game_search_events')->count()===($source?5:4)
                && DB::table('lost_game_recovery_hints')->count()===($source?5:4)
                && DB::table('lost_game_recovery_reviews')->count()===4);
        }
        self::check(DB::table('users')->where('id',$f['ids']['erased'])->exists()
            &&!DB::table('users')->where('id',$f['ids']['deleted'])->exists()
            &&DB::table('play_session_credits')->count()===1
            &&(!$hasFavorites || DB::table(ResourceFavoriteSchema::TABLE)->where('user_id',$f['ids']['preserved'])->count()===($favoritesAtBackup?1:0))
            &&self::ownerDigest($f['ids']['preserved'],$f['files']['preserved'])===$f['preserved']
            &&(string)DB::table('users')->where('id',$f['ids']['catalog'])->value('banned_at')===$f['catalog_ban']);
    }

    /** Only the separately guarded CI legacy source, after its real migration. */
    public static function seedPostBackupFavorites(JournalRestoreContext $context,string $directory): void
    {
        $context->connection();
        $f=self::read($directory);
        self::check(($f['favorites_at_backup']??true)===false
            && ResourceFavoriteSchema::available(DB::connection())
            && !DB::table(ResourceFavoriteSchema::TABLE)->exists()
            && app(DatabaseErasureJournal::class)->head(app(DatabaseErasureJournal::class)->snapshot())===$f['baseline']);
        foreach (['erased','deleted'] as $role) {
            DB::table(ResourceFavoriteSchema::TABLE)->insert(['user_id'=>$f['ids'][$role],
                'resource_id'=>$f['resource'],'created_at'=>now()]);
        }
        self::check(DB::table(ResourceFavoriteSchema::TABLE)->count()===2);
    }

    private static function seedCollection(int $user,int $resource,string $role): int
    {
        $id=DB::table(ResourceCollectionSchema::COLLECTIONS)->insertGetId([
            'user_id'=>$user,'title'=>'Synthetic resource collection '.$role,'revision'=>1,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table(ResourceCollectionSchema::ITEMS)->insert(['collection_id'=>$id,'resource_id'=>$resource,'created_at'=>now()]);
        return (int)$id;
    }

    public static function seedPostBackupCollections(JournalRestoreContext $context,string $directory): void
    {
        $context->connection();
        $f=self::read($directory);
        self::check(($f['collections_at_backup']??true)===false
            && ResourceCollectionSchema::available(DB::connection())
            && !DB::table(ResourceCollectionSchema::COLLECTIONS)->exists()
            && !DB::table(ResourceCollectionSchema::ITEMS)->exists()
            && app(DatabaseErasureJournal::class)->head(app(DatabaseErasureJournal::class)->snapshot())===$f['baseline']);
        foreach (['erased','deleted'] as $role) self::seedCollection($f['ids'][$role],$f['resource'],$role);
        self::check(DB::table(ResourceCollectionSchema::COLLECTIONS)->count()===2 && DB::table(ResourceCollectionSchema::ITEMS)->count()===2);
    }

    public static function erase(JournalRestoreContext $context,string $directory): array
    {
        self::configure($context);
        $f=self::read($directory);
        $journal=app(DatabaseErasureJournal::class);
        self::check($journal->head($journal->snapshot())===$f['baseline']);
        $erased=User::findOrFail($f['ids']['erased']);
        self::check(app(PlaytimePrivacy::class)->erase($erased,1)===2);
        // The narrow erasure must leave P04 data untouched.
        self::check(DB::table('games_savegames')->where('user_id',$erased->id)->exists()
            &&DB::table('user_game_states')->where('user_id',$erased->id)->exists()
            &&DB::table('user_resource_favorites')->where('user_id',$erased->id)->exists()
            &&DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$erased->id)->exists()
            &&DB::table(ResourceCollectionSchema::ITEMS)->whereIn('collection_id',DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$erased->id)->select('id'))->exists()
            &&Storage::disk(ContentAttachments::DISK)->exists('images/'.$f['files']['erased']));
        self::check(app(P04Privacy::class)->erase($erased,2)===3);
        app(IsolatedAccountErasure::class)->eraseForJournalFixture(User::findOrFail($f['ids']['deleted']),0,$context);
        if (!empty($f['lost_retention'])) LostRetentionJournalFixture::erase($f['lost_retention'],$f['ids']);
        self::verifyErased($f,true);
        $rows=$journal->snapshot();
        self::check(array_column(array_slice($rows,1),'scope')===self::expectedScopes($directory));
        return ['head'=>$journal->head($rows),'erased_accounts'=>2,'promotion_authorized'=>false];
    }

    public static function expectedScopes(string $directory): array
    {
        $f=self::read($directory);
        return ['playtime','playtime','p04','p04','account',
            ...(!empty($f['lost_retention'])?LostRetentionJournalFixture::SCOPES:[])];
    }

    public static function verify(JournalRestoreContext $context,string $directory): array
    {
        self::configure($context);
        $f=self::read($directory);
        self::verifyErased($f);
        $journal=app(DatabaseErasureJournal::class);
        $rows=$journal->snapshot();
        self::check(array_column(array_slice($rows,1),'scope')===self::expectedScopes($directory)
            &&$rows[1]['digest']===$f['baseline']['digest']);
        self::check((int)DB::table('playtime_generations')->where('user_id',$f['ids']['erased'])->value('generation')===4
            &&(int)DB::table('playtime_generations')->where('user_id',$f['ids']['preserved'])->value('generation')===1
            &&!DB::table('playtime_community_consents')->where('enabled',true)->exists()
            &&DB::table('play_sessions')->where('user_id',$f['ids']['preserved'])->value('state')==='superseded');
        foreach ([0,1,2,3] as $generation) {
            try {
                app(PlaySessions::class)->start(User::findOrFail($f['ids']['erased']),$f['game']['game'],$f['game']['file'],self::KEY,$generation);
                throw new RuntimeException('Stale client accepted after restore.');
            } catch (HttpExceptionInterface $error) {self::check($error->getStatusCode()===409);}
        }
        if (!empty($f['lost_register'])) {
            $previous=config('preservation.lost_game_register_enabled');
            config(['preservation.lost_game_register_enabled'=>true]);
            try {
                foreach ([0,1,2,3] as $generation) {
                    try {
                        app(\App\Services\LostGameRecoveryHints::class)->submit(
                            User::findOrFail($f['ids']['erased']),(int)$f['game']['game'],2,'Stale synthetic hint',$generation);
                        throw new RuntimeException('Register accepted a request in restore quarantine.');
                    } catch (HttpExceptionInterface $error) {self::check($error->getStatusCode()===404);}
                    // Both independent barriers survive restore. The register
                    // gate takes precedence while the external epoch is unacknowledged.
                    try {
                        app(\App\Services\PlaytimeGeneration::class)->requireCurrent(
                            User::findOrFail($f['ids']['erased']),$generation);
                        throw new RuntimeException('Stale register generation accepted after restore.');
                    } catch (HttpExceptionInterface $error) {self::check($error->getStatusCode()===409);}
                }
            } finally {config(['preservation.lost_game_register_enabled'=>$previous]);}
            LostRegisterJournalFixture::verify($f['lost_register'],$f['ids'],!empty($f['lost_retention']));
        }
        return ['head'=>$journal->head($rows),'erased_accounts'=>2,'preserved_history_and_files'=>true,
            'physical_account_absent'=>true,'stale_generations_rejected'=>4,'promotion_authorized'=>false];
    }
}
