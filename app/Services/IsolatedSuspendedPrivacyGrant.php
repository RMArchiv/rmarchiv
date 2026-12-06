<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Synthetic S1 rehearsal only. No HTTP endpoint, command, credential exchange,
 * real identity proof, session or persistent production grant is created.
 */
final class IsolatedSuspendedPrivacyGrant
{
    private bool $active = false;
    private bool $consumed = false;
    private string $outcome = 'approved';

    private function __clone() {}

    public function __serialize(): array
    {
        throw new \LogicException('Synthetic privacy grants cannot be serialized.');
    }

    public function __unserialize(array $data): void
    {
        throw new \LogicException('Synthetic privacy grants cannot be deserialized.');
    }

    private function __construct(
        private int $subject,
        private string $action,
        private int $expires,
        private string $case,
    ) {}

    private static function isolated(): void
    {
        $db=DB::connection('mysql');
        abort_unless(app()->runningInConsole() && app()->environment('testing')
            && getenv('GITHUB_ACTIONS')==='true' && getenv('RMARCHIV_TEST_ISOLATED')==='1'
            && config('database.default')==='mysql' && $db->getDatabaseName()==='rmarchiv_test'
            && $db->getConfig('username')==='rmarchiv_test' && $db->getConfig('host')==='127.0.0.1'
            && config('session.driver')==='array' && config('cache.default')==='array',403);
    }

    private static function synthetic(User $actor): void
    {
        abort_unless($actor->isBanned() && str_starts_with($actor->name,'ci-suspended-privacy-')
            && $actor->email===$actor->name.'@example.invalid',403);
    }

    /** Simulates an already manually verified and separately approved request. */
    public static function approve(User $subject, array $review): self
    {
        self::isolated();
        $fresh=User::findOrFail($subject->id);
        self::synthetic($fresh);
        abort_unless(array_keys($review)===['case','subject','action','identity_method','identity_verified',
            'separately_approved','expires','delivery']
            && is_string($review['case']) && preg_match('/\Aci-s1-[a-z0-9-]{1,48}\z/',$review['case'])
            && $review['subject']===(int)$fresh->id
            && in_array($review['action'],['export','erase'],true)
            && in_array($review['identity_method'],['verified-channel','alternative-reviewed'],true)
            && $review['identity_verified']===true && $review['separately_approved']===true
            && is_int($review['expires']) && $review['expires']>now()->timestamp
            && $review['expires']<=now()->timestamp+3600
            && $review['delivery']===($review['action']==='export'?'secure-expiring-transfer':'confirmation-only'),403);
        return new self((int)$fresh->id,$review['action'],$review['expires'],$review['case']);
    }

    /** Every internal use rechecks context, target and action. */
    public function actor(User $actor,string $action): User
    {
        self::isolated();
        abort_unless($this->active && !$this->consumed && $this->expires>now()->timestamp
            && $this->subject===(int)$actor->id && $this->action===$action,403);
        $fresh=User::findOrFail($actor->id);
        self::synthetic($fresh);
        return $fresh;
    }

    private function run(User $actor,string $action,callable $fn): mixed
    {
        self::isolated();
        abort_if($this->active || $this->consumed || $this->subject!==(int)$actor->id || $this->action!==$action,403);
        $this->active=true;
        try {
            $fresh=$this->actor($actor,$action);
            $result=$fn($fresh);
            $this->outcome='completed';
            return $result;
        } catch (\Throwable $e) {
            $this->outcome='failed';
            throw $e;
        } finally {
            $this->active=false;
            $this->consumed=true;
        }
    }

    public function export(User $actor): array
    {
        return $this->run($actor,'export',function ($fresh) {
            $records=iterator_to_array(app(P04Privacy::class)->records($fresh,$this),false);
            foreach ($records as $record) {
                abort_if($record['kind']==='ownership_review_required'
                    || ($record['kind']==='collection_attachment' && ($record['status']??null)!=='available'),409);
            }
            return $records;
        });
    }

    public function erase(User $actor,int $generation): int
    {
        return $this->run($actor,'erase',fn($fresh)=>app(P04Privacy::class)->erase($fresh,$generation,$this));
    }

    /** Synthetic case receipt contains no data payload, contact or identity document. */
    public function receipt(): array
    {
        return ['case'=>$this->case,'action'=>$this->action,'consumed'=>$this->consumed,'outcome'=>$this->outcome,'production_authorized'=>false];
    }
}
