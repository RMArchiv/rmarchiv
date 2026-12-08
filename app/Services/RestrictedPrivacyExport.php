<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Only an atomically consumed restricted delivery can enter these read paths. */
final class RestrictedPrivacyExport
{
    private function __construct(private readonly array $claim) {}
    private function __clone() {}
    public function __serialize(): array {throw new \LogicException('Export grants cannot be persisted.');}
    public function __unserialize(array $data): void {throw new \LogicException('Export grants cannot be restored.');}

    public function actor(User $actor,string $action): User
    {
        abort_unless($action==='export' && Auth::guard('web')->guest()
            && PrivacyDeliveryStore::enabled() && (int)$actor->id===$this->claim['subject'],403);
        return app(PrivacyDeliveryStore::class)->checkClaim($this->claim,(int)$actor->id);
    }

    public static function download(int $id,string $session): Response
    {
        abort_unless(Auth::guard('web')->guest(),403);
        $store=app(PrivacyDeliveryStore::class);
        $claim=$store->claim($id,$session);
        $grant=new self($claim);
        try {
            $body=DB::transaction(function () use ($id,$grant) {
                $actor=User::query()->lockForUpdate()->findOrFail($id);
                $grant->actor($actor,'export');
                $body='';
                foreach (app(P04Privacy::class)->records($actor,$grant) as $record) {
                    abort_if($record['kind']==='ownership_review_required'
                        || ($record['kind']==='collection_attachment' && ($record['status']??null)!=='available'),409);
                    $line=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
                    abort_if(strlen($body)+strlen($line)+15>16*1024*1024,413);
                    $body.=$line;
                }
                $grant->actor($actor,'export');
                return $body."{\"kind\":\"end\"}\n";
            });
        } finally {
            $finished=$store->finish($claim,$id);
        }
        abort_unless($finished,403);
        return response($body,200,[
            'Content-Type'=>'application/x-ndjson',
            'Content-Disposition'=>'attachment; filename="rmarchiv-privacy.ndjson"',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
