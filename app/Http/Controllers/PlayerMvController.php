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
            $path = storage_path('app/public/'.$gamefile->filename);
            $game = Game::whereId($gamefile->game_id)->first();

            $index = PlayerIndexjson::whereGamefileId($gamefileid)->firstOrFail();
            $zip = new \ZipArchive();
            abort_unless($zip->open($path) === true, 404);
            $fp = $zip->getFromName($index->value.'index.html');
            $zip->close();
            abort_if($fp === false, 404);

            return view('playermv.index', [
                'gamefileid' => $gamefileid,
                'game'       => $game,
                'index'      => $fp,
            ]);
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

            return response()->download($path);
        }

        $index = PlayerIndexjson::whereGamefileId($gamefileid)->first();

        $path = storage_path('app/public/'.$gf->filename);

        $zip = new \ZipArchive();
        abort_unless($zip->open($path) === true, 404);
        $fp = $zip->getFromName($index->value.$filename);
        $zip->close();
        abort_if($fp === false, 404);

        $t = 'application/octet-stream';
        // Loading fails when js or css have wrong mimetype
        if (str_ends_with($filename, '.js')) {
            $t = 'application/javascript';
        } elseif (str_ends_with($filename, '.css')) {
            $t = 'text/css';
        }

        return response($fp, 200)->header('Content-Type', $t);
    }
}
