<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserList;
use App\Models\UserListItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Owner-only P04 scope, independent of collection flags and catalog visibility. */
final class P04Privacy
{
    public function actor(User $actor): User
    {
        return app(PlaytimePrivacy::class)->authorize($actor);
    }

    private function lists(User $actor)
    {
        return DB::table('user_lists')->where('user_id',$actor->id);
    }

    private function items(User $actor)
    {
        // The live parent establishes scope. A historical attribution alone
        // does not establish ownership of an orphan or a foreign collection.
        return DB::table('user_list_items')->where('user_id',$actor->id)
            ->whereIn('list_id',$this->lists($actor)->select('id'));
    }

    private const LIST_FIELDS=['title','desc_md','desc_html','is_public','user_id'];
    private const ITEM_FIELDS=['content_id','content_type','position','list_id','user_id'];

    private function candidateTypes(string $type): array
    {
        return [strtolower($type),strtolower($type===UserList::class?'App\\UserList':'App\\UserListItem')];
    }

    private function stableHistory($owned,string $type,User $actor)
    {
        $table=$type===UserList::class?'user_lists':'user_list_items';
        return $owned->whereNotExists(function ($history) use ($type,$table,$actor) {
            $history->selectRaw('1')->from('revisions as history')
                ->whereIn(DB::raw('LOWER(TRIM(history.revisionable_type))'),$this->candidateTypes($type))
                ->whereColumn('history.revisionable_id',$table.'.id')
                ->where(function ($changed) use ($type,$actor,$table) {
                    // Only a canonical positive ID agreeing with the live
                    // owner/parent is evidence. Null old value is allowed
                    // for creation, but a missing new value is ambiguous.
                    $changed->where(function ($owner) use ($actor) {
                        $owner->where('history.key','user_id')
                            ->where(fn($value)=>$value->whereNull('history.new_value')
                                ->orWhereRaw('BINARY history.new_value != ?',[(string)$actor->id])
                                ->orWhere(fn($old)=>$old->whereNotNull('history.old_value')
                                    ->whereRaw('BINARY history.old_value != ?',[(string)$actor->id])));
                    });
                    if ($type===UserListItem::class) {
                        $changed->orWhere(function ($parent) use ($table) {
                            $parent->where('history.key','list_id')
                                ->where(fn($value)=>$value->whereNull('history.new_value')
                                    ->orWhereRaw('BINARY history.new_value != CAST('.$table.'.list_id AS CHAR)')
                                    ->orWhere(fn($old)=>$old->whereNotNull('history.old_value')
                                        ->whereRaw('BINARY history.old_value != CAST('.$table.'.list_id AS CHAR)')));
                        });
                    }
                });
        });
    }

    private function revisions(User $actor)
    {
        // Historical source (cbb6eec9, ccc803e3) establishes these exact model
        // names and tables only. SQL's default collation is not identity evidence.
        return DB::table('revisions')->where('user_id',$actor->id)->where(function ($q) use ($actor) {
            $stableLists=$this->stableHistory($this->lists($actor),UserList::class,$actor);
            $stableItems=$this->stableHistory($this->items($actor),UserListItem::class,$actor)
                ->whereIn('list_id',(clone $stableLists)->select('id'));
            foreach ([[UserList::class,$stableLists,self::LIST_FIELDS],
                [UserListItem::class,$stableItems,self::ITEM_FIELDS]] as [$type,$owned,$fields]) {
                $q->orWhere(fn($kind)=>$kind->whereRaw('BINARY revisionable_type = ?',[$type])
                    ->whereIn(DB::raw('BINARY `key`'),$fields)
                    ->whereIn('revisionable_id',$owned->select('id')));
            }
        });
    }

    /** Only aggregate indicators, never foreign IDs, authors or historical payloads. */
    private function ownershipConflicts(User $actor): array
    {
        $parentItems=DB::table('user_list_items')->whereIn('list_id',$this->lists($actor)->select('id'));
        $items=DB::table('user_list_items')->where(fn($q)=>$q->where('user_id',$actor->id)
            ->orWhereIn('list_id',$this->lists($actor)->select('id')))
            ->whereNotIn('id',$this->items($actor)->select('id'))->exists();
        $revisions=false;
        foreach ([[UserList::class,$this->lists($actor)],
            [UserListItem::class,$parentItems]] as [$type,$targets]) {
            $revisions=$revisions || DB::table('revisions')
                ->whereIn(DB::raw('LOWER(TRIM(revisionable_type))'),$this->candidateTypes($type))
                ->where(fn($q)=>$q->where('user_id',$actor->id)->orWhereIn('revisionable_id',$targets->select('id')))
                ->whereNotIn('id',$this->revisions($actor)->select('id'))->exists();
        }
        // Cross-context list uploads must not be silently omitted from the scope.
        $media=DB::table('content_attachments')->where(fn($q)=>$q
            ->where(fn($own)=>$own->where('user_id',$actor->id)->where('context','list'))
            ->orWhereIn('list_id',$this->lists($actor)->select('id')))
            ->whereNotIn('filename',$this->media($actor)->where(fn($q)=>$q->whereNull('list_id')
                ->orWhereIn('list_id',$this->lists($actor)->select('id')))->select('filename'))->exists();
        return array_keys(array_filter(['collection_item'=>$items,'collection_revision'=>$revisions,
            'collection_attachment'=>$media,'legacy_media'=>$this->legacyMediaConflict($actor)]));
    }

    /** Historical public URLs carry no ownership evidence. Never read or remove their bytes. */
    private function legacyMediaConflict(User $actor): bool
    {
        $texts=$this->lists($actor)->select('id')
            ->selectRaw('CAST(desc_md AS BINARY) AS md, CAST(desc_html AS BINARY) AS html')->lazyById(100);
        foreach ($texts as $row) {
            if ($this->unverifiedMedia($actor,$row->md) || $this->unverifiedMedia($actor,$row->html)) return true;
        }
        foreach ($this->revisions($actor)->whereIn('key',['desc_md','desc_html'])->select('id')
            ->selectRaw('CAST(old_value AS BINARY) AS prior, CAST(new_value AS BINARY) AS next')->lazyById(100) as $row) {
            if ($this->unverifiedMedia($actor,$row->prior) || $this->unverifiedMedia($actor,$row->next)) return true;
        }
        return false;
    }

    private function unverifiedMedia(User $actor,?string $text): bool
    {
        // Decode common historical link encodings for detection only, never for filesystem access.
        $text=rawurldecode(html_entity_decode($text??'',ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if (stripos($text,'/storage/attachments/')!==false) return true;
        $names=ContentAttachments::names($text);
        foreach ($names as $name) {
            $text=preg_replace('~'.preg_quote(ContentAttachments::URL_PREFIX.$name,'~').'(?![a-zA-Z0-9._-])~','',$text);
            if (!$this->media($actor)->where('filename',$name)->where(fn($q)=>$q->whereNull('list_id')
                ->orWhereIn('list_id',$this->lists($actor)->select('id')))->exists()) return true;
        }
        return stripos($text,ContentAttachments::URL_PREFIX)!==false;
    }

    private function media(User $actor)
    {
        return DB::table('content_attachments')->where('user_id',$actor->id)->where('context','list')
            ->whereNull('news_id')->whereNull('report_id')->whereNull('game_id')->whereNull('event_id')->whereNull('comment_id');
    }

    private function mediaPath(string $name): ?string
    {
        abort_unless(preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:jpg|jpeg|png|gif|webp)\z/D',$name),409);
        $disk=Storage::disk(ContentAttachments::DISK);
        $root=realpath($disk->path(''));
        $folder=$disk->path(ContentAttachments::FOLDER);
        $path=$disk->path(ContentAttachments::FOLDER.'/'.$name);
        // Missing storage folder is not proof of erasure. Never follow symlinks.
        abort_unless($root!==false && realpath($folder)===$root.DIRECTORY_SEPARATOR.ContentAttachments::FOLDER,503);
        abort_if(is_link($path),409);
        if (!file_exists($path)) return null;
        abort_unless(realpath($path)===$root.DIRECTORY_SEPARATOR.ContentAttachments::FOLDER.DIRECTORY_SEPARATOR.$name
            && is_file($path),409);
        return $path;
    }

    public function favoriteTableAvailable(): bool
    {
        try {
            return ResourceFavoriteSchema::available(DB::connection());
        } catch (\RuntimeException $error) {
            abort(409,'Resource favorites schema requires review.');
        }
    }

    public function resourceCollectionTablesAvailable(): bool
    {
        try {
            return ResourceCollectionSchema::available(DB::connection());
        } catch (\RuntimeException $error) {
            abort(409,'Resource collection schema requires review.');
        }
    }

    public function lostGameTablesAvailable(): bool
    {
        try {
            return app(LostGamePrivacy::class)->available(DB::connection());
        } catch (\RuntimeException $error) {
            abort(409,'Lost-game privacy schema requires review.');
        }
    }

    /** Streaming JSON records: raw bytes encoded in base64, not interpreted as saves or images. */
    public function records(User $actor,IsolatedSuspendedPrivacyGrant|RestrictedPrivacyExport|null $grant=null): iterable
    {
        $actor=$grant?$grant->actor($actor,'export'):$this->actor($actor);
        $hasFavorites=$this->favoriteTableAvailable();
        $hasCollections=$this->resourceCollectionTablesAvailable();
        $hasLostGames=$this->lostGameTablesAvailable();
        yield ['kind'=>'manifest','version'=>1,'scope'=>'P04','binary_encoding'=>'base64',
            'snapshot'=>false,'backup_copies_included'=>false];
        foreach ($this->ownershipConflicts($actor) as $scope) {
            yield ['kind'=>'ownership_review_required','scope'=>$scope];
        }
        foreach (app(BackupPrivacy::class)->records($actor) as $record) yield $record;
        if ($hasLostGames) {
            foreach (app(LostGamePrivacy::class)->records($actor) as $record) yield $record;
        }
        foreach (\App\Support\BoardUnread::records($actor) as $record) yield $record;
        foreach (\App\Support\BoardReactions::records($actor) as $record) yield $record;
        foreach (\App\Support\BoardSubscriptions::records($actor) as $record) yield $record;
        // Additive migration may still be pending. Privacy scope is independent of the feature flag.
        if ($hasFavorites) {
            foreach (DB::table('user_resource_favorites')->where('user_id',$actor->id)
                ->select('id','resource_id','created_at')->lazyById(100) as $row) {
                yield ['kind'=>'resource_favorite','resource_id'=>(int)$row->resource_id,'created_at'=>$row->created_at];
            }
        }
        if ($hasCollections) {
            $owned=DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$actor->id);
            foreach ((clone $owned)->select('id','revision','created_at','updated_at')->selectRaw('CAST(title AS BINARY) AS title')->lazyById(100) as $row) {
                yield ['kind'=>'resource_collection','id'=>(int)$row->id,'title'=>$row->title,
                    'revision'=>(int)$row->revision,'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
            }
            foreach (DB::table(ResourceCollectionSchema::ITEMS)->whereIn('collection_id',$owned->select('id'))
                ->select('id','collection_id','resource_id','created_at')->lazyById(100) as $row) {
                yield ['kind'=>'resource_collection_item','collection_id'=>(int)$row->collection_id,
                    'resource_id'=>(int)$row->resource_id,'created_at'=>$row->created_at];
            }
        }
        foreach (app(PersonalLibrary::class)->export($actor,$grant) as $record) yield ['kind'=>'library']+$record;
        foreach ($this->lists($actor)->select('id','is_public','created_at','updated_at')
            ->selectRaw('CAST(title AS BINARY) AS title, CAST(desc_md AS BINARY) AS description, CAST(desc_html AS BINARY) AS description_html')
            ->lazyById(100) as $row) {
            yield ['kind'=>'collection','id'=>(int)$row->id,'title'=>$row->title,'description'=>$row->description,
                'description_html_base64'=>base64_encode($row->description_html ?? ''),
                'is_public'=>(bool)$row->is_public,'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
        }
        foreach ($this->items($actor)->lazyById(200) as $row) {
            yield ['kind'=>'collection_item','id'=>(int)$row->id,'list_id'=>(int)$row->list_id,
                'content_id'=>(int)$row->content_id,'content_type'=>$row->content_type,
                'position'=>$row->position===null?null:(int)$row->position,
                'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
        }
        foreach ($this->revisions($actor)->select('id','revisionable_type','revisionable_id','key','created_at','updated_at')
            ->selectRaw('CAST(old_value AS BINARY) AS old_value, CAST(new_value AS BINARY) AS new_value')
            ->lazyById(100) as $row) {
            // Actor attribution and unrelated account identifiers are not P04 payloads.
            if (!in_array($row->key,['title','desc_md','desc_html','is_public','content_id','content_type','position','list_id'],true)) continue;
            // Exact historical revision bytes even if an old row is not valid UTF-8.
            yield ['kind'=>'collection_revision','id'=>(int)$row->id,'target'=>$row->revisionable_type===UserList::class?'collection':'collection_item',
                'target_id'=>(int)$row->revisionable_id,'field'=>$row->key,
                'old_base64'=>$row->old_value===null?null:base64_encode($row->old_value),
                'new_base64'=>$row->new_value===null?null:base64_encode($row->new_value),
                'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
        }
        foreach (app(PlaytimePrivacy::class)->records($actor,$grant) as $record) yield $record;
        foreach (DB::table('games_savegames')->where('user_id',$actor->id)->lazyById(20) as $row) {
            yield ['kind'=>'savegame','id'=>(int)$row->id,'gamefile_id'=>(int)$row->gamefile_id,
                'slot_id'=>(int)$row->slot_id,'stored_base64'=>base64_encode($row->save_data),
                'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
        }
        foreach ($this->media($actor)->lazyById(20,'filename') as $row) {
            $record=['kind'=>'collection_attachment','filename'=>$row->filename,
                'list_id'=>$row->list_id===null?null:(int)$row->list_id,'bound_at'=>$row->bound_at,
                'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
            if ($row->list_id!==null && !$this->lists($actor)->where('id',$row->list_id)->exists()) {
                // A contradictory legacy ownership binding needs operator review.
                $record['status']='ownership_conflict';
                unset($record['list_id']);
                yield $record;
                continue;
            }
            // Export exact bytes of all own list uploads, not just currently referenced images.
            // A missing/unreadable file is explicitly reported, never silently replaced.
            try {
                $path=$this->mediaPath($row->filename);
                $size=$path===null?false:@filesize($path);
                $data=$size!==false && $size<=2*1024*1024?@file_get_contents($path,false,null,0,2*1024*1024+1):false;
                if ($data!==false && strlen($data)===$size) {
                    $record['status']='available';
                    $record['bytes_base64']=base64_encode($data);
                    $record['sha256']=hash('sha256',$data);
                } else {
                    $record['status']=$path===null?'missing':'unavailable';
                }
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $record['status']='unavailable';
            }
            yield $record;
        }
    }

    /**
     * DB commit revokes every list-media binding and draft first. Keep ownership
     * rows as a durable cleanup receipt until the actual bytes have been removed.
     * Failure is not reported as success. Retrying uses the NEW generation.
     */
    public function erase(User $actor,int $generation,?IsolatedSuspendedPrivacyGrant $grant=null): int
    {
        return $this->eraseScoped($actor,$generation,$grant,null);
    }

    /** Offline replay only; use the existing ownership and media checks, not a second deletion implementation. */
    public function replayErasure(User $actor,int $generation,\App\Support\JournalRestoreContext $context): int
    {
        $context->configureStorage();
        $context->actor($actor);
        return $this->eraseScoped($actor,$generation,null,$context);
    }

    public function replayPendingCleanup(User $actor,\App\Support\JournalRestoreContext $context): void
    {
        $context->configureStorage();
        $fresh=$context->actor($actor);
        $this->cleanup($fresh,app(PlaytimeGeneration::class)->current($fresh),null,$context);
    }

    private function eraseScoped(User $actor,int $generation,?IsolatedSuspendedPrivacyGrant $grant,
        ?\App\Support\JournalRestoreContext $context): int
    {
        $this->lostGameTablesAvailable();
        app(DatabaseErasureJournal::class)->requireTransactionalScope('p04');
        $next=DB::transaction(function () use ($actor,$generation,$grant,$context) {
            $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
            if ($context) $context->actor($fresh);
            elseif ($grant) $grant->actor($fresh,'erase');
            else abort_if($fresh->isBanned(),403);
            $hasFavorites=$this->favoriteTableAvailable();
            $hasCollections=$this->resourceCollectionTablesAvailable();
            // Lock the live parents before checking attribution and deleting.
            $this->lists($fresh)->orderBy('id')->lockForUpdate()->get(['id']);
            abort_if($this->ownershipConflicts($fresh)!==[],409);
            $generations=app(PlaytimeGeneration::class);
            $next=$generations->advance($fresh,$generation);
            // Do not touch anomalous cross-owner or cross-context bindings.
            abort_if($this->media($fresh)->whereNotNull('list_id')->whereNotIn('list_id',$this->lists($fresh)->select('id'))->exists(),409);
            abort_if(DB::table('content_attachments')->where('context','list')->where('user_id',$fresh->id)
                ->where(fn($q)=>$q->whereNotNull('news_id')->orWhereNotNull('report_id')->orWhereNotNull('game_id')->orWhereNotNull('event_id')->orWhereNotNull('comment_id'))->exists(),409);
            abort_if(DB::table('content_attachments')->whereIn('list_id',$this->lists($fresh)->select('id'))
                ->where(fn($q)=>$q->where('user_id','!=',$fresh->id)->orWhere('context','!=','list'))->exists(),409);
            app(CommunityPlaytimeConsent::class)->revokeForErasure($fresh);
            DB::table('play_sessions')->where('user_id',$fresh->id)->delete();
            DB::table('user_manual_playtimes')->where('user_id',$fresh->id)->delete();
            DB::table('user_game_states')->where('user_id',$fresh->id)->delete();
            if ($hasFavorites) {
                DB::table('user_resource_favorites')->where('user_id',$fresh->id)->delete();
            }
            if ($hasCollections) {
                $owned=DB::table(ResourceCollectionSchema::COLLECTIONS)->where('user_id',$fresh->id);
                DB::table(ResourceCollectionSchema::ITEMS)->whereIn('collection_id',(clone $owned)->select('id'))->delete();
                $owned->delete();
            }
            app(LostGamePrivacy::class)->eraseHints($fresh);
            DB::table('games_savegames')->where('user_id',$fresh->id)->delete();
            $this->revisions($fresh)->delete();
            $this->media($fresh)->update(['list_id'=>null,'bound_at'=>now(),'updated_at'=>now()]);
            $this->items($fresh)->delete();
            $this->lists($fresh)->delete();
            // A committed DB tombstone also covers interrupted attachment cleanup.
            if (!$context) app(DatabaseErasureJournal::class)->append($fresh,'p04',$next);
            return $next;
        },3);

        // Only rows invalidated by the committed transaction are eligible. A new
        // upload after the commit is a new draft and cannot match this predicate.
        $this->cleanup($actor,$next,$grant,$context);
        return $next;
    }

    private function cleanup(User $actor,int $generation,?IsolatedSuspendedPrivacyGrant $grant,
        ?\App\Support\JournalRestoreContext $context): void
    {
        DB::transaction(function () use ($actor,$generation,$grant,$context) {
            $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
            if ($context) $context->actor($fresh);
            elseif ($grant) $grant->actor($fresh,'erase');
            else abort_if($fresh->isBanned(),403);
            app(PlaytimeGeneration::class)->requireCurrent($fresh,$generation);
            $pending=$this->media($fresh)->whereNull('list_id')->whereNotNull('bound_at');
            foreach ($pending->lazyById(20,'filename') as $row) {
                $path=$this->mediaPath($row->filename);
                if ($path!==null) {
                    try {
                        $deleted=Storage::disk(ContentAttachments::DISK)->delete(ContentAttachments::FOLDER.'/'.$row->filename);
                    } catch (\Throwable) {
                        abort(503);
                    }
                    abort_unless($deleted && !file_exists($path) && !is_link($path),503);
                }
                (clone $pending)->where('filename',$row->filename)->delete();
            }
        });
    }
}
