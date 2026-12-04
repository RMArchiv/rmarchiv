<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CommunityPlaytimeConsent
{
    public const POLICY_VERSION=1;

    public function get(User $actor): array
    {
        $actor=app(PlaytimePrivacy::class)->authorize($actor);
        $row=DB::table('playtime_community_consents')->where('user_id',$actor->id)->first();
        return [
            'enabled'=>$row && (bool)$row->enabled && (int)$row->policy_version===self::POLICY_VERSION,
            'revision'=>(int)($row->revision??0),
            'policy_version'=>self::POLICY_VERSION,
        ];
    }

    public function replace(User $actor,bool $enabled,int $revision,int $policy,int $generation): array
    {
        abort_unless($policy===self::POLICY_VERSION && $revision>=0,409);
        return DB::transaction(function () use ($actor,$enabled,$revision,$generation) {
            $actor=User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($actor->isBanned(),403);
            app(PlaytimeGeneration::class)->requireCurrent($actor,$generation);
            $current=$this->get($actor);
            abort_unless($current['revision']===$revision && $revision<PHP_INT_MAX,409);
            // Revocation must remain possible independently of feature flags.
            abort_if($enabled && config('playtime.community_consent_enabled')!==true,404);
            $next=$revision+1;
            DB::table('playtime_community_consents')->updateOrInsert(['user_id'=>$actor->id],[
                'enabled'=>$enabled,'policy_version'=>self::POLICY_VERSION,'revision'=>$next,'changed_at'=>now(),
            ]);
            return ['enabled'=>$enabled,'revision'=>$next,'policy_version'=>self::POLICY_VERSION];
        },3);
    }

    /** Caller holds the common user lock. Erasure also revokes participation. */
    public function revokeForErasure(User $actor): void
    {
        $row=DB::table('playtime_community_consents')->where('user_id',$actor->id)->first();
        if (!$row) return;
        abort_if((int)$row->revision>=PHP_INT_MAX,409);
        DB::table('playtime_community_consents')->where('user_id',$actor->id)->update([
            'enabled'=>false,'revision'=>(int)$row->revision+1,'changed_at'=>now(),
        ]);
    }

    public function export(User $actor): ?array
    {
        $row=DB::table('playtime_community_consents')->where('user_id',$actor->id)->first();
        return $row?['kind'=>'community_consent','enabled'=>(bool)$row->enabled,
            'policy_version'=>(int)$row->policy_version,'changed_at'=>$row->changed_at]:null;
    }
}
