<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 * (c) 2018 by Gabriel 'Ghabry' Kind
 */

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GamesFile;
use App\Models\PlayerIndexjson;

class PlayerMvController extends Controller
{
    public function index($gamefileid)
    {
        if (\Auth::check()) {
            $gamefile = GamesFile::findOrFail($gamefileid);
            $this->authorize('play', $gamefile);
            $game = Game::whereId($gamefile->game_id)->first();

            $index = PlayerIndexjson::whereGamefileId($gamefileid)->firstOrFail();
            $fp = app(\App\Services\PlayerArchive::class)->member($gamefile->filename, $index->value.'index.html');

            return response()->view('playermv.index', [
                'gamefileid' => $gamefileid,
                'game'       => $game,
                'index'      => $fp,
            ])->header('Cache-Control', 'private, no-store');
        } else {
            return redirect()->action('IndexController@index');
        }
    }

    public function deliver($gamefileid, $filename)
    {
        $gf = GamesFile::findOrFail($gamefileid);
        $this->authorize('play', $gf);
        // OrangeMouseData is broken outside of Chrome browser -_-
        if ($filename == 'js/plugins/OrangeMouseData.js') {
            $path = public_path('mv/'.$filename);

            abort_unless(is_file($path) && !is_link($path) && realpath($path) === $path, 404);
            return response()->download($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }

        $index = PlayerIndexjson::whereGamefileId($gamefileid)->firstOrFail();
        $reader = app(\App\Services\PlayerArchive::class);
        $reader->validateMember($filename);
        $fp = $reader->member($gf->filename, $index->value.$filename);

        $t = 'application/octet-stream';
        // Loading fails when js or css have wrong mimetype
        if (str_ends_with($filename, '.js')) {
            $t = 'application/javascript';
        } elseif (str_ends_with($filename, '.css')) {
            $t = 'text/css';
        }

        return response($fp, 200, ['Content-Type' => $t, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
