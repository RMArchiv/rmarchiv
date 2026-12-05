<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GamesSavegame;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SavegameWrites
{
    /** Preserve legacy payload/slot semantics, serialize with P04 erasure. */
    public function store(User $actor,int $file,array $slots,?int $expectedGeneration=null): int
    {
        $generation=$expectedGeneration ?? app(PlaytimeGeneration::class)->current($actor);
        return DB::transaction(function () use ($actor,$file,$slots,$generation) {
            $fresh=User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_if($fresh->isBanned(),403);
            app(PlaytimeGeneration::class)->requireCurrent($fresh,$generation);
            foreach ($slots as $slot=>$data) {
                GamesSavegame::updateOrCreate([
                    'user_id'=>$fresh->id,'gamefile_id'=>$file,'slot_id'=>(int)$slot,
                ],['save_data'=>$data]);
            }
            return count($slots);
        },3);
    }
}
