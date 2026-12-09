<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v1;

use Carbon\Carbon;
use App\Models\Game;
use App\Models\GamesFile;
use App\Models\GamesDeveloper;
use App\Models\PlayerFileHash;
use App\Http\Controllers\Controller;
use App\Models\PlayerFileGamefileRel;

/**
 * Class EasyRPGController
 * @package App\Http\Controllers\Api\v1
 *
 * Class for EasyRPG related stuff
 */
class EasyRPGController extends Controller
{
    /**
     * return index of all gamefile_ids with filehash
     * @return array
     */
    public function index()
    {
        $hashes = PlayerFileGamefileRel::where('orig_filename', 'like', '%rpg_rt.ldb%')
            ->join('games_files', 'games_files.id', '=', 'player_file_gamefile_rel.gamefile_id')
            ->where('games_files.forbidden', 0)->whereNull('games_files.deleted_at')
            ->whereIn('games_files.game_id', Game::catalogVisible()->select('id'))
            ->join('player_file_hashes', 'player_file_hashes.id', 'player_file_gamefile_rel.file_hash_id')
            ->select([
                'player_file_gamefile_rel.gamefile_id',
                'player_file_hashes.filehash',
            ])
            ->get();

        $array = [
            'type'  => 'hashlist',
            'count' => $hashes->count(),
            'data'  => $hashes->toArray(),
        ];

        return response()->json($array)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Get all filenames with hash.
     * @param $ldbhash
     * @return array
     */
    public function show($ldbhash)
    {
        $hash = PlayerFileHash::whereFilehash($ldbhash)->first();
        $rel = $hash ? PlayerFileGamefileRel::whereFileHashId($hash->id)->whereIn('gamefile_id', GamesFile::where('forbidden', 0)->whereHas('game', fn ($query) => $query->catalogVisible())->select('id'))->first() : null;
        $gamefile = $rel ? GamesFile::where('forbidden', 0)->find($rel->gamefile_id) : null;
        if (!$gamefile) { return response()->json(['message' => 'Hash not found.'], 404)->header('Cache-Control', 'private, no-store'); }
        $gamefileid = $gamefile->id;

        //Lade Spielinformationen
        $game = Game::catalogVisible()->whereId($gamefile->game_id)->first();
        if (!$game) { return response()->json(['message' => 'Game not found.'], 404)->header('Cache-Control', 'private, no-store'); }

        //Fülle Array
        $array = [
            'type'      => 'RpgGame',
            'version'   => 'rmapi_v1',
            'data_date' => Carbon::now()->toDateTimeString(),
            'data'      => [
                'identifier'   => $ldbhash,
                'title'        => $game->title,
                'subtitle'     => $game->subtitle,
                'release_date' => Carbon::create($gamefile->release_year, $gamefile->release_month, $gamefile->release_day)->toDateString(),
                'developers'   => '',
                'language'     => $game->language?->short,
                'engine'       => $game->maker?->short,
                'release_type' => $gamefile->gamefiletype?->short,
                'files'        => '',
            ],
        ];

        //Lade Entwickler
        $array['data']['developers'] = $game->visibleCatalogDevelopers(null)->pluck('name')->all();

        //Lade Dateien
        $files = PlayerFileGamefileRel::whereGamefileId($gamefileid)->get();
        $t = [];
        foreach ($files as $f) {
            $t[$f->orig_filename] = $f->filehash->filehash;
        }
        $array['data']['files'] = $t;

        return response()->json($array)->header('Cache-Control', 'private, no-store');
    }
}
