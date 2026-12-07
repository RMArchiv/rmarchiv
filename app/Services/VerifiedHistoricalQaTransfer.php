<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Developer;
use App\Models\Game;
use App\Models\User;
use App\Support\DeveloperVisibility;
use App\Support\GameSearch;
use App\Support\GameVisibility;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The operator must independently isolate all DEV writers before calling this.
 * All mutations and database postconditions execute in a single transaction.
 */
final class VerifiedHistoricalQaTransfer
{
    private const MUTABLE = [
        'games'=>['id',[3794,3795],0],
        'developer'=>['id',[2579,2580],0],
        'internal_qa_audit'=>['game_id',[3794,3795],2],
        'internal_qa_developer_audit'=>['developer_id',[2579,2580],2],
    ];

    public function __construct(private HistoricalQaBackupEvidence $evidence, private HistoricalQaBackupInventory $backup,
        private HistoricalQaInventory $inventory, private HistoricalQaTransfer $transfer)
    {
    }

    /** The same implementation is exercised on the independent synthetic CI database. */
    public function execute(string $directory, string $database, string $server, int $owner, string $revision,
        string $pin, string $expected, ?string $expectedState = null): array
    {
        $this->check(DB::transactionLevel()===0 && preg_match('/\A[a-f0-9]{64}\z/',$expected)===1
            && ($expectedState===null || preg_match('/\A[a-f0-9]{64}\z/',$expectedState)===1),
            'Dedicated transaction and exact expected digests required.');
        $proof=$this->evidence->verifyProof($directory,$server,$database,$owner,$revision,$pin);
        $baseline=$proof['current'];
        return DB::transaction(function () use ($database,$server,$owner,$expected,$expectedState,$proof,$baseline) {
            $identity=$this->backup->identify($database,$server);
            $preview=$this->inventory->inspect($owner,true);
            $this->check(hash_equals($expected,$preview['digest']),'Historical inventory changed after preview.');
            $capture=$this->backup->capture($owner,$preview,$identity,true);
            $this->check(DB::connection()->getPdo()->inTransaction(),'Inventory must not end the transfer transaction.');
            $this->check(time()<=$proof['expires_at'],'Evidence expired before transfer.');
            $this->check($baseline->server_version===$capture['server_version']
                && HistoricalQaBackupEvidence::same($baseline->media,$this->object($capture['media']))
                && hash_equals($baseline->preview->preserved_digest,$preview['preserved_digest']),
                'Source identity, media or preserved inventory drift.');
            $this->check($this->transactionalTargets($database),'All four mutation tables must be InnoDB.');
            if ($preview['changes']===['games'=>0,'developers'=>0]) {
                // A repeat is strictly read-only. Require the exact full post-state
                // digest from the first successful invocation, not only its flags.
                $state=$this->stateDigest($capture);
                $this->check($expectedState!==null && hash_equals($expectedState,$state),'Repeat requires the exact committed post-state digest.');
                $this->compareUnchangedTables($baseline->tables,$capture['tables'],true);
                $roles=$this->visibility($owner);
                $this->check(time()<=$proof['expires_at'],'Evidence expired during repeat.');
                return ['mode'=>'verified-no-op','changes'=>$preview['changes'],'after_digest'=>$preview['digest'],
                    'state_digest'=>$state,'tables'=>count($capture['tables']),'roles'=>$roles];
            }
            $this->check($expectedState===null && HistoricalQaBackupEvidence::same($baseline->preview,$this->object($preview))
                && HistoricalQaBackupEvidence::same($baseline->tables,$this->object($capture['tables'])),
                'Actual DEV baseline differs from the verified current inventory.');
            $protected=$this->protectedRows();
            $schemas=$this->mutableSchemas();
            // The positive role/catalog controls must exist before mutation too.
            $controls=$this->publicControls();
            $this->check(time()<=$proof['expires_at'],'Evidence expired before mutation.');
            $after=$this->transfer->applyLocked($owner,$preview);
            $afterCapture=$this->backup->capture($owner,$after,$identity,true);
            $this->check(DB::connection()->getPdo()->inTransaction(),'Postconditions must remain in the transfer transaction.');
            $this->compareUnchangedTables($baseline->tables,$afterCapture['tables'],true);
            $this->check($protected===$this->protectedRows() && $schemas===$this->mutableSchemas()
                && $controls===$this->publicControls()
                && HistoricalQaBackupEvidence::same($baseline->media,$this->object($afterCapture['media'])),
                'Non-target rows, schema, public controls or media changed.');
            $roles=$this->visibility($owner);
            $this->check(time()<=$proof['expires_at'],'Evidence expired during transfer.');
            return ['mode'=>'verified-apply','changes'=>$preview['changes'],'after_digest'=>$after['digest'],
                'state_digest'=>$this->stateDigest($afterCapture),'tables'=>count($afterCapture['tables']),'roles'=>$roles];
        },1);
    }

    private function compareUnchangedTables(object $baseline, array $after, bool $classified): void
    {
        $before=(array)$baseline;
        $this->check(array_keys($before)===array_keys($after) || (count($before)===count($after)
            && !array_diff_key($before,$after)), 'Application table set changed.');
        foreach ($before as $name=>$row) {
            if (!isset(self::MUTABLE[$name])) {
                $this->check(HistoricalQaBackupEvidence::same($row,$this->object($after[$name])),'Non-target table changed.');
            } else {
                $this->check($after[$name]['rows']===$row->rows+($classified?self::MUTABLE[$name][2]:0),'Unexpected target-table row count.');
                if (self::MUTABLE[$name][2]===0) {
                    $this->check($after[$name]['schema_sha256']===$row->schema_sha256,'Parent table schema changed.');
                }
            }
        }
    }

    private function transactionalTargets(string $database): bool
    {
        $rows=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',$database)
            ->whereIn('TABLE_NAME',array_keys(self::MUTABLE))->pluck('ENGINE','TABLE_NAME')->all();
        return count($rows)===4 && array_unique(array_values($rows))===['InnoDB'];
    }

    private function protectedRows(): array
    {
        $digests=[];
        foreach (self::MUTABLE as $table=>[$column,$ids]) {
            $hash=hash_init('sha256');
            foreach (DB::table($table)->whereNotIn($column,$ids)->orderBy('id')->cursor() as $row) {
                hash_update($hash,serialize($row)."\n");
            }
            $digests[$table]=hash_final($hash);
        }
        return $digests;
    }

    private function mutableSchemas(): array
    {
        $schemas=[];
        foreach (array_keys(self::MUTABLE) as $table) {
            $definition=(array)DB::selectOne('SHOW CREATE TABLE '. $table);
            $sql=$definition['Create Table']??'';
            $this->check(is_string($sql) && $sql!=='','Unable to confirm target schema.');
            // Inserting audit rows advances the table-level AUTO_INCREMENT
            // counter. The actual schema must otherwise be identical.
            $schemas[$table]=preg_replace('/\bAUTO_INCREMENT=[0-9]+\b/','AUTO_INCREMENT=counter',$sql);
            // MariaDB omits the option entirely when the counter is 1.
            $schemas[$table]=str_replace(' AUTO_INCREMENT=counter','',$schemas[$table]);
        }
        return $schemas;
    }

    private function publicControls(): array
    {
        $game=Game::catalogVisible(false)->whereNotIn('games.id',array_keys(HistoricalQaInventory::GAMES))->orderBy('games.id')->value('games.id');
        $developer=DeveloperVisibility::apply(Developer::query(),false)
            ->whereNotIn('developer.id',array_keys(HistoricalQaInventory::DEVELOPERS))->orderBy('developer.id')->value('developer.id');
        $this->check($game!==null && $developer!==null,'Public positive controls missing.');
        return [(int)$game,(int)$developer];
    }

    /** Query and authorization proof, not a substitute for the HTTP/browser matrix. */
    private function visibility(int $ownerId): int
    {
        $owner=User::findOrFail($ownerId);
        $admin=User::whereHasRole('admin')->whereNull('banned_at')->where('id','<>',$ownerId)->orderBy('id')->get(['id','banned_at'])
            ->first(fn ($user)=>!$user->isBanned() && $user->hasRole('admin'));
        // The real DEV deployment uses "user", not the synthetic "member"
        // role name. A roleless authenticated account must be denied as well.
        $member=User::query()->whereNull('banned_at')->orderBy('id')->get(['id','banned_at'])
            ->first(fn ($user)=>!$user->isBanned() && !$user->hasRole(['admin','owner','moderator','banned']));
        $this->check($admin!==null && $member!==null,'Separate eligible admin and member required for role proof.');
        $games=array_keys(HistoricalQaInventory::GAMES);
        $developers=array_keys(HistoricalQaInventory::DEVELOPERS);
        [$publicGame,$publicDeveloper]=$this->publicControls();
        foreach ([null,$member,$admin,$owner] as $i=>$viewer) {
            $staff=$i>=2;
            $this->check(GameVisibility::allowsInternalQa($viewer)===$staff
                && DeveloperVisibility::allowsInternalQa($viewer)===$staff,'Staff authorization differs.');
            $this->check(Game::catalogVisible(GameVisibility::allowsNsfw($viewer))->whereIn('games.id',$games)->count()===0
                && DeveloperVisibility::apply(Developer::query(),false)->whereIn('developer.id',$developers)->count()===0
                && GameSearch::query('RMArchiv-QA-TEST',$viewer)->whereIn('games.id',$games)->count()===0,
                'QA objects appear in a public catalog or search.');
            $this->check(Game::visibleTo($viewer)->whereIn('games.id',$games)->count()===($staff?2:0)
                && Developer::visibleTo($viewer)->whereIn('developer.id',$developers)->count()===($staff?2:0)
                && Game::catalogVisible(GameVisibility::allowsNsfw($viewer))->where('games.id',$publicGame)->exists()
                && DeveloperVisibility::apply(Developer::query(),false)->where('developer.id',$publicDeveloper)->exists(),
                'Role visibility or public positive control differs.');
        }
        return 4;
    }

    private function stateDigest(array $capture): string
    {
        unset($capture['captured_at']);
        return hash('sha256',json_encode($capture,JSON_THROW_ON_ERROR));
    }

    private function object(array $value): object
    {
        return json_decode(json_encode($value,JSON_THROW_ON_ERROR),false,64,JSON_THROW_ON_ERROR);
    }

    private function check(bool $valid,string $message): void
    {
        if (!$valid) throw new DomainException($message);
    }
}
