<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Own submissions and attributed actions, never third-party evidence. */
final class LostGamePrivacy
{
    private const TABLES = [
        'lost_game_search_events'=>['id','game_id','revision','state','actor_id','created_at','restore_epoch','retention_nonce'],
        'lost_game_recovery_hints'=>['id','search_event_id','submitted_by','hint','created_at','retention_nonce'],
        'lost_game_recovery_reviews'=>['id','search_event_id','proposed_by','reviewed_by','state','created_at','reviewed_at','retention_nonce'],
        'lost_game_visibility_guards'=>['game_id','public_key'],
        'lost_game_file_guards'=>['game_id','gamefile_id','recovered_event_id'],
    ];
    private const MIGRATIONS = [
        '2026_12_12_030000_create_lost_game_search_events',
        '2026_12_12_040000_create_lost_game_recovery_hints',
        '2026_12_12_050000_create_lost_game_recovery_reviews',
        '2026_12_12_060000_revoke_lost_search_on_visibility_loss',
        '2026_12_12_070000_create_lost_game_file_guards',
    ];

    /** Only an entirely absent or a complete transactional candidate is supported. */
    public function available(Connection $db): bool
    {
        $schema=$db->getSchemaBuilder();
        $engines=$db->table('information_schema.TABLES')->where('TABLE_SCHEMA',$db->getDatabaseName())
            ->whereIn('TABLE_NAME',array_keys(self::TABLES))->pluck('ENGINE','TABLE_NAME')->all();
        $ledger=$db->table('migrations')->whereIn('migration',self::MIGRATIONS)
            ->selectRaw('migration, COUNT(*) AS entries')->groupBy('migration')->pluck('entries','migration')->all();
        $gameKey=$schema->hasColumn('games','lost_register_public');
        $fileKey=$schema->hasColumn('games_files','lost_register_available');
        if (!$engines && !$ledger && !$gameKey && !$fileKey) return false;
        if (count($engines)!==count(self::TABLES) || count($ledger)!==count(self::MIGRATIONS)
            || !$gameKey || !$fileKey || array_filter($ledger,fn($count)=>(int)$count!==1)) {
            throw new RuntimeException('Lost-game privacy schema requires review.');
        }
        foreach (self::TABLES as $table=>$columns) {
            if (($engines[$table]??null)!=='InnoDB' || array_diff($columns,$schema->getColumnListing($table))) {
                throw new RuntimeException('Lost-game privacy schema requires review.');
            }
        }
        return true;
    }

    private const ACTORS = [
        'lost_game_search_events'=>['actor_id'],
        'lost_game_recovery_hints'=>['submitted_by'],
        'lost_game_recovery_reviews'=>['proposed_by','reviewed_by'],
    ];

    /** Exact allowlist, never a generic exception for unknown dependencies. */
    public function ownsActorColumn(string $table,string $column): bool
    {
        return in_array($column,self::ACTORS[$table]??[],true);
    }

    public function requireNoRawActor(Connection $db,int $actorId): void
    {
        if (!$this->available($db)) return;
        foreach (self::ACTORS as $table=>$columns) {
            foreach ($columns as $column) {
                if ($db->table($table)->where($column,$actorId)->exists()) {
                    throw new RuntimeException('Unresolved lost-register actor reference.');
                }
            }
        }
    }

    /** Physical-account erasure only, in the existing isolated transaction. */
    public function detachModeration(Connection $db,int $actorId): void
    {
        if (!$this->available($db)) return;
        if ($db->transactionLevel()<1) throw new RuntimeException('Moderation attribution requires a transaction.');
        // P04 must have erased the hint body before physical deletion.
        if ($db->table('lost_game_recovery_hints')->where('submitted_by',$actorId)->exists()) {
            throw new RuntimeException('Unresolved lost-register hint erasure.');
        }
        foreach (self::ACTORS as $table=>$columns) {
            if ($table==='lost_game_recovery_hints') continue;
            foreach ($columns as $column) {
                $db->table($table)->where($column,$actorId)->update([$column=>null]);
            }
        }
        $this->requireNoRawActor($db,$actorId);
    }

    /** Caller holds the common user lock inside the journaled P04 transaction. */
    public function eraseHints(User $actor): void
    {
        $db=DB::connection();
        if (!$this->available($db)) return;
        if ($db->transactionLevel()<1) throw new RuntimeException('Hint erasure requires a transaction.');
        // Keep only the linked historical row, not its text or actor.
        // A redacted row can never be used for a new recovery approval.
        $db->table('lost_game_recovery_hints')->where('submitted_by',$actor->id)
            ->update(['submitted_by'=>null,'hint'=>'']);
    }

    /** Caller is the existing authorized P04 export path, including restricted delivery. */
    public function records(User $actor): iterable
    {
        if (!$this->available(DB::connection())) return;
        $events='lost_game_search_events';
        foreach (DB::table($events)->where('actor_id',$actor->id)
            ->select('id','game_id','revision','state','created_at')->lazyById(100) as $row) {
            yield ['kind'=>'lost_game_search_action','game_id'=>(int)$row->game_id,
                'revision'=>(int)$row->revision,'state'=>$row->state,'created_at'=>$row->created_at];
        }
        foreach (DB::table('lost_game_recovery_hints as hint')->join($events.' as event','event.id','=','hint.search_event_id')
            ->where('hint.submitted_by',$actor->id)
            ->select('hint.id','event.game_id','event.revision','hint.hint','hint.created_at')
            ->lazyById(100,'hint.id','id') as $row) {
            yield ['kind'=>'lost_game_recovery_hint','game_id'=>(int)$row->game_id,
                'revision'=>(int)$row->revision,'hint'=>$row->hint,'created_at'=>$row->created_at];
        }
        foreach (['proposed_by','reviewed_by'] as $column) {
            foreach (DB::table('lost_game_recovery_reviews as review')->join($events.' as event','event.id','=','review.search_event_id')
                ->where('review.'.$column,$actor->id)
                ->select('review.id','event.game_id','event.revision','review.state','review.created_at','review.reviewed_at')
                ->lazyById(100,'review.id','id') as $row) {
                // A proposer receives only their own action, not the other
                // moderator's decision, identity or any linked evidence.
                yield ['kind'=>'lost_game_recovery_action','game_id'=>(int)$row->game_id,
                    'revision'=>(int)$row->revision,
                    'action'=>$column==='proposed_by'?'proposed':$row->state,
                    'created_at'=>$column==='proposed_by'?$row->created_at:$row->reviewed_at];
            }
        }
    }
}
