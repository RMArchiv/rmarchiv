<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PlaytimeGeneration
{
    public function current(User $actor): int
    {
        return (int)(DB::table('playtime_generations')->where('user_id',$actor->id)->value('generation') ?? 0);
    }

    /** Caller holds the common users row lock, shared with every playtime mutation. */
    public function requireCurrent(User $actor,int $generation): void
    {
        abort_unless($generation>=0 && $this->current($actor)===$generation,409);
    }

    /** Caller holds the same lock. No game IDs, timestamps or history in this barrier. */
    public function advance(User $actor,int $generation): int
    {
        $this->requireCurrent($actor,$generation);
        abort_if($generation>=PHP_INT_MAX,409);
        $next=$generation+1;
        DB::table('playtime_generations')->updateOrInsert(['user_id'=>$actor->id],['generation'=>$next]);
        return $next;
    }
}
