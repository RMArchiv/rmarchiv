<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Carbon\Carbon;
use Carbon\PHPStan\AbstractMacro;
use Illuminate\Http\Request;

class GamesController extends Controller
{
    public function index($datetime){
        if (!ctype_digit((string) $datetime) || strlen((string) $datetime) > 10 || (int) $datetime > 253402300799) {
            return response()->json(['message' => 'Invalid timestamp.'], 422);
        }
        $games = Game::catalogVisible()->with(['catalogDevelopers' => fn ($query) => $query->visibleTo(request()->user())])->where('updated_at', '>=', Carbon::createFromTimestamp($datetime))->get();
        $games->each(function (Game $game) {
            $game->setAttribute('developers', $game->catalogDevelopers
                ->map(fn ($developer) => ['id' => $developer->id, 'name' => $developer->name])->values());
            $game->unsetRelation('catalogDevelopers');
        });

        $ret = [
            'info' => [
                'endpoint' => 'gamelist',
                'datetime' => $datetime,
            ],
            'data' => $games
        ];

        return $ret;
    }
}
