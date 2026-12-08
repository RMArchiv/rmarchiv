<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * S1 delivery proposal: isolated CI only, not a login mechanism or web route.
 * The synthetic web identity represents a future separately verified session.
 * The one-shot capability stays in memory; no payload or grant enters a backup.
 */
final class IsolatedAccountExportDelivery
{
    private bool $claimed=false;

    private function __construct(
        private readonly IsolatedSuspendedPrivacyGrant $grant,
        private readonly int $subject,
        private readonly string $session,
        private readonly string $identity,
        private readonly int $generation,
        private readonly int $expires,
    ) {}

    private function __clone() {}

    public function __serialize(): array
    {
        throw new \LogicException('Export capabilities must not be persisted.');
    }

    public function __unserialize(array $data): void
    {
        throw new \LogicException('Export capabilities must not be restored.');
    }

    private static function identity(User $actor): string
    {
        $row=DB::table('users')->where('id',$actor->id)->first(['id','created_at']);
        abort_unless($row,403);
        return app(DatabaseErasureJournal::class)->identity($row);
    }

    public static function prepare(User $subject,array $review): self
    {
        abort_unless(($review['action']??null)==='export',403);
        // Existing grant enforces the disposable CI and synthetic-account boundary.
        $grant=IsolatedSuspendedPrivacyGrant::approve($subject,$review);
        abort_unless((int)Auth::guard('web')->id()===(int)$subject->id,403);
        $session=session()->getId();
        abort_unless(is_string($session)&&$session!=='',403);
        return new self($grant,(int)$subject->id,$session,self::identity($subject),
            app(PlaytimeGeneration::class)->current($subject),$review['expires']);
    }

    public function download(): Response
    {
        $actor=Auth::guard('web')->user();
        abort_unless($actor instanceof User && (int)$actor->id===$this->subject
            && hash_equals($this->session,session()->getId())
            && !$this->claimed && now()->timestamp<$this->expires,403);
        $fresh=User::findOrFail($this->subject);
        abort_unless(hash_equals($this->identity,self::identity($fresh)),403);
        app(PlaytimeGeneration::class)->requireCurrent($fresh,$this->generation);
        // Claim before reading any payload. A failed transfer requires a new
        // separately approved review; no old capability can be retried.
        $this->claimed=true;
        $records=$this->grant->export($fresh);
        $body='';
        foreach ($records as $record) {
            $line=json_encode($record,JSON_THROW_ON_ERROR)."\n";
            abort_if(strlen($body)+strlen($line)>16*1024*1024,413);
            $body.=$line;
        }
        $body.="{\"kind\":\"end\"}\n";
        app(PlaytimeGeneration::class)->requireCurrent($fresh,$this->generation);
        abort_unless(now()->timestamp<$this->expires,403);
        return response($body,200,[
            'Content-Type'=>'application/x-ndjson',
            'Content-Disposition'=>'attachment; filename="rmarchiv-privacy.ndjson"',
            'Cache-Control'=>'private, no-store, max-age=0',
            'Pragma'=>'no-cache',
            'X-Content-Type-Options'=>'nosniff',
            'Referrer-Policy'=>'no-referrer',
        ]);
    }
}
