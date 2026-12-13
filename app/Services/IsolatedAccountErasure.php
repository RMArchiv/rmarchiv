<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Offline physical-account deletion rehearsal for disposable CI only.
 * No runtime route, command, operator authorization or backup integration.
 * All other writers must be stopped. Unknown ownership is never reassigned.
 */
final class IsolatedAccountErasure
{
    private const P04 = ['user_lists','user_list_items','games_savegames','user_game_states',
        'user_manual_playtimes','play_sessions','playtime_generations','playtime_community_consents','user_resource_favorites',ResourceCollectionSchema::COLLECTIONS];
    private const ACCOUNT = ['user_settings','user_role_user','permission_user','sessions','user_online',
        'board_read_posts','board_read_states','board_threads_tracker','board_post_reactions','board_thread_subscriptions'];

    private function database(?\App\Support\JournalRestoreContext $context=null): Connection
    {
        if ($context) return $context->connection();
        $db=DB::connection('mysql');
        if (!app()->runningInConsole() || !app()->environment('testing')
            || getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
            || config('database.default')!=='mysql' || $db->getDatabaseName()!=='rmarchiv_test'
            || $db->getConfig('username')!=='rmarchiv_test' || $db->getConfig('host')!=='127.0.0.1'
            || config('session.driver')!=='array' || config('cache.default')!=='array') {
            throw new RuntimeException('Physical deletion rehearsal is restricted to disposable CI.');
        }
        return $db;
    }

    /** Block all recognized non-P04 account dependencies, including non-FK legacy rows. */
    private function dependencies(Connection $db,User $actor,bool $after): void
    {
        $metadata=app(ResourceMetadataActorPrivacy::class)->available($db);
        $lost=app(LostGamePrivacy::class);
        $hasLost=$lost->available($db);
        $columns=$db->table('information_schema.COLUMNS')->where('TABLE_SCHEMA',$db->getDatabaseName())
            ->select('TABLE_NAME','COLUMN_NAME')->get();
        foreach ($columns as $column) {
            $table=$column->TABLE_NAME;
            $name=$column->COLUMN_NAME;
            if ($table==='users') continue;
            if ($hasLost && $lost->ownsActorColumn($table,$name)) {
                if ($after) abort_if($db->table($table)->where($name,$actor->id)->exists(),409);
                continue;
            }
            // These exact audit references are anonymized before account removal.
            if (!$after && $table==='backup_permission_audit' && in_array($name,['actor_id','target_user_id'],true)) continue;
            if (!$after && $table==='resource_metadata_claims'
                && $metadata
                && in_array($name,['recorded_by','reviewed_by','published_by','withdrawn_by'],true)) continue;
            if (!preg_match('/\A(?:.*_user_id|user_id|actor_id|causer_id|bannable_id|created_by_id|subject_id|recorded_by|reviewed_by|published_by|withdrawn_by|owner_id|created_by|updated_by|deleted_by|author_id)\z/',$name)) continue;
            if ($name==='user_id' && in_array($table,self::ACCOUNT,true)) continue;
            if (!$after && $name==='user_id' && in_array($table,self::P04,true)) continue;
            $query=$db->table($table)->where($name,$actor->id);
            if (!$after && $table==='content_attachments' && $name==='user_id') {
                $query->where('context','!=','list');
            }
            if (!$after && $table==='revisions' && $name==='user_id') {
                $query->whereNotIn(DB::raw('BINARY revisionable_type'),[\App\Models\UserList::class,\App\Models\UserListItem::class]);
            }
            abort_if($query->exists(),409);
        }
        abort_if($db->table('user_settings')->where('user_id',$actor->id)->where('avatar_path','!=','')->exists(),409);
        foreach (['user_role_user','permission_user'] as $table) {
            abort_if($db->table($table)->where('user_id',$actor->id)
                ->where(fn($q)=>$q->whereNull('user_type')->orWhereRaw('BINARY user_type != ?',[User::class]))->exists(),409);
        }
        // Unknown FK columns to users are blockers too, regardless of delete rule.
        $foreign=$db->table('information_schema.KEY_COLUMN_USAGE')->where('TABLE_SCHEMA',$db->getDatabaseName())
            ->where('REFERENCED_TABLE_NAME','users')->where('REFERENCED_COLUMN_NAME','id')
            ->select('TABLE_NAME','COLUMN_NAME')->get();
        foreach ($foreign as $column) {
            if (!$after && $hasLost && $lost->ownsActorColumn($column->TABLE_NAME,$column->COLUMN_NAME)) continue;
            if ($column->COLUMN_NAME==='user_id' && in_array($column->TABLE_NAME,self::ACCOUNT,true)) continue;
            if (!$after && $column->TABLE_NAME==='backup_permission_audit'
                && in_array($column->COLUMN_NAME,['actor_id','target_user_id'],true)) continue;
            if (!$after && $column->TABLE_NAME==='resource_metadata_claims'
                && $metadata
                && in_array($column->COLUMN_NAME,['recorded_by','reviewed_by','published_by','withdrawn_by'],true)) continue;
            if (!$after && $column->COLUMN_NAME==='user_id'
                && in_array($column->TABLE_NAME,[...self::P04,'content_attachments'],true)) continue;
            abort_if($db->table($column->TABLE_NAME)->where($column->COLUMN_NAME,$actor->id)->exists(),409);
        }
    }

    public function erase(User $actor,int $generation): void
    {
        $this->eraseScoped($actor,$generation,null,false);
    }

    /** Source and replay operations restricted to the named synthetic deleted account. */
    public function eraseForJournalFixture(User $actor,int $generation,\App\Support\JournalRestoreContext $context): void
    {
        $this->eraseScoped($actor,$generation,$context,false);
    }

    public function replayErasure(User $actor,int $generation,\App\Support\JournalRestoreContext $context): void
    {
        $this->eraseScoped($actor,$generation,$context,true);
    }

    private function eraseScoped(User $actor,int $generation,?\App\Support\JournalRestoreContext $context,bool $replay): void
    {
        $db=$this->database($context);
        app(DatabaseErasureJournal::class)->requireTransactionalScope('account',$db);
        $fresh=$db->transaction(function () use ($db,$actor,$context) {
            $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
            // Restrict to explicitly named synthetic rehearsal accounts, not arbitrary users.
            if ($context) {
                $context->actor($fresh);
                abort_unless(str_ends_with($fresh->name,'-deleted'),403);
            } else {
                abort_unless(str_starts_with($fresh->name,'ci-account-erasure-')
                    && $fresh->email===$fresh->name.'@example.invalid' && !$fresh->isBanned(),403);
            }
            $this->dependencies($db,$fresh,false);
            return $fresh;
        });
        // Preserve the existing two-phase attachment cleanup contract. A failed
        // cleanup never deletes the account, and the next generation permits retry.
        if ($context) $context->configureStorage();
        $next=$replay
            ? app(P04Privacy::class)->replayErasure($fresh,$generation,$context)
            : app(P04Privacy::class)->erase($fresh,$generation);
        $db->transaction(function () use ($db,$fresh,$next,$replay) {
            $fresh=User::query()->lockForUpdate()->findOrFail($fresh->id);
            app(PlaytimeGeneration::class)->requireCurrent($fresh,$next);
            if (!$replay) app(DatabaseErasureJournal::class)->append($fresh,'account',$next);
            // Generation and disabled consent are the intentional P04 replay
            // barriers until physical deletion, which cascades them below.
            foreach (['playtime_generations','playtime_community_consents'] as $table) {
                $db->table($table)->where('user_id',$fresh->id)->delete();
            }
            foreach (['actor_id','target_user_id'] as $column) {
                $db->table('backup_permission_audit')->where($column,$fresh->id)->update([$column=>null]);
            }
            app(ResourceMetadataActorPrivacy::class)->pseudonymize((int)$fresh->id,$db);
            app(LostGamePrivacy::class)->detachModeration($db,(int)$fresh->id);
            $this->dependencies($db,$fresh,true);
            foreach (self::ACCOUNT as $table) {
                $db->table($table)->where('user_id',$fresh->id)->delete();
            }
            $db->table('password_resets')->where('email',$fresh->email)->delete();
            abort_unless($db->table('users')->where('id',$fresh->id)->delete()===1,409);
        });
    }
}
