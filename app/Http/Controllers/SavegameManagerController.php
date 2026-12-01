<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\GamesFile;
use Illuminate\Http\Request;
use App\Helpers\PlayerHelper;
use App\Models\GamesSavegame;
use PhpBinaryReader\BinaryReader;

class SavegameManagerController extends Controller
{
    public function index()
    {
        $savegames = GamesSavegame::whereUserId(\Auth::id())
            ->whereHas('exportGamefile.game')
            ->with(['exportGamefile.game.maker', 'exportGamefile.gamefiletype'])
            ->select('gamefile_id')->selectRaw('MAX(updated_at) as updated_at, COUNT(*) as save_count')
            ->groupBy('gamefile_id')->orderByDesc('updated_at')->get();

        return view('savegamemanager.index', [
            'games' => $savegames,
        ]);
    }

    public function show($gamefile_id)
    {
        if (\Auth::check()) {
            $savegames = GamesSavegame::whereUserId(\Auth::id())
                ->where('gamefile_id', '=', $gamefile_id)
                ->orderBy('slot_id', 'asc')
                ->get();

            $gamefile = GamesFile::withTrashed()->whereHas('game')->findOrFail($gamefile_id);
            if ($gamefile->trashed()) {
                abort_unless($savegames->isNotEmpty(), 404);
            }

            $array = [];

            foreach ($savegames as $savegame) {
                $t['id'] = $savegame->id;
                $t['slot'] = $savegame->slot_id;
                // MV saves and damaged/old LSD saves must remain downloadable.
                try {
                    $t['data'] = $gamefile->trashed() ? [] : $this->get_lsd_headerdata($savegame->save_data, $gamefile_id);
                } catch (\Throwable $e) {
                    $t['data'] = [];
                }
                $t['date'] = $savegame->updated_at;

                $array[] = $t;
            }

            return view('savegamemanager.show', [
                'savegames'   => $array,
                'gamefile_id' => $gamefile_id,
                'gamefile'    => $gamefile,
            ]);
        } else {
            return redirect()->action('IndexController@index');
        }
    }

    public function get_lsd_headerdata($data, $gamefile_id)
    {
        $data = base64_decode($data, true);
        if ($data === false || !str_starts_with($data, "\x0bLcfSaveData")) {
            return [];
        }

        $br = new BinaryReader($data);

        $array = [];
        $br->setPosition(0);

        $array['header']['length'] = $br->readInt8();
        $array['header']['data'] = $br->readString($array['header']['length']);

        $cat = $br->readInt8();
        $br->readInt8();
        $br->readInt8();
        $array[$cat]['date']['length'] = $br->readInt8();
        $array[$cat]['date']['data'] = $br->readString($array[$cat]['date']['length']);

        $array[$cat]['char1_name']['idx'] = $br->readInt8();
        $array[$cat]['char1_name']['length'] = $br->readInt8();
        $array[$cat]['char1_name']['data'] = $br->readString($array[$cat]['char1_name']['length']);

        $array[$cat]['char1_level']['idx'] = $br->readInt8();
        $array[$cat]['char1_level']['length'] = $br->readInt8();
        $array[$cat]['char1_level']['data'] = $br->readInt8();

        $array[$cat]['char1_hp']['idx'] = $br->readInt8();
        $array[$cat]['char1_hp']['length'] = $br->readInt8();
        if ($array[$cat]['char1_hp']['length'] == 2) {
            $array[$cat]['char1_hp']['data'] = $br->readInt16();
        } else {
            $array[$cat]['char1_hp']['data'] = $br->readInt8();
        }

        $array[$cat]['char1_face']['idx'] = $br->readInt8();
        $array[$cat]['char1_face']['length'] = $br->readInt8();
        $array[$cat]['char1_face']['data'] = $br->readString($array[$cat]['char1_face']['length']);
        $array[$cat]['char1_face']['img_idx'] = $br->readInt8();

        if (! is_null($array[$cat]['char1_face']['img_idx'])) {
            $pc = new Player2kController();
            $files = json_decode($pc->deliver_indexjson($gamefile_id), true);

            $file = $files['faceset/'.strtolower($array[$cat]['char1_face']['data'])] ?? null;
            if ($file === null) {
                $array[$cat]['char1_face']['url'] = '';
                return $array;
            }

            $file = action('Player2kController@deliver_files', [$gamefile_id, $file]);

            $array[$cat]['char1_face']['url'] = $file;
        } else {
            $array[$cat]['char1_face']['url'] = '';
        }

        return $array;
    }

    public function delete($savegame_id)
    {
        $save = GamesSavegame::whereUserId(\Auth::id())->findOrFail($savegame_id);
        $this->authorize('delete', $save);
        $gamefileId = $save->gamefile_id;
        $save->delete();

        $file = GamesFile::withTrashed()->whereHas('game')->find($gamefileId);
        return $file && (!$file->trashed() || GamesSavegame::whereUserId(\Auth::id())->whereGamefileId($gamefileId)->exists())
            ? redirect()->action('SavegameManagerController@show', $gamefileId)
            : redirect()->action('SavegameManagerController@index');
    }

    public function download($savegame_id)
    {
        if (\Auth::check()) {
            $save = GamesSavegame::whereUserId(\Auth::id())->findOrFail($savegame_id);
            $this->authorize('view', $save);
            $decoded = base64_decode($save->save_data, true);
            $isLsd = $decoded !== false && str_starts_with($decoded, "\x0bLcfSaveData");
            $data = $isLsd ? $decoded : $save->save_data;

            $filename = 'Save'.str_pad($save->slot_id, 2, '0', STR_PAD_LEFT).($isLsd ? '.lsd' : '.save');
            $headers = [
                'Content-type'        => 'application/octet-stream',
                'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                ];

            return \Response::make($data, 200, $headers);
        }
    }

    public function store(Request $request)
    {
        if (\Auth::check()) {
            $this->validate($request, [
                'slot'        => 'required|integer|min:1|max:15',
                'file'        => 'required|file|max:47',
                'gamefile_id' => 'required|integer',
            ]);

            GamesFile::findOrFail($request->input('gamefile_id'));
            $data = file_get_contents($request->file('file')->getRealPath());
            if (!is_string($data) || !str_starts_with($data, "\x0bLcfSaveData") || !\App\Services\SavegamePayload::validData(base64_encode($data))) {
                return redirect()->back()->withErrors(['file' => __('app.invalid_savegame')]);
            }

            if (PlayerHelper::getSavegameValidation($data) == true) {
                $check = GamesSavegame::whereGamefileId($request->get('gamefile_id'))
                    ->where('user_id', '=', \Auth::id())
                    ->where('slot_id', '=', $request->get('slot'))
                    ->first();

                if (! $check) {
                    $save = new GamesSavegame();
                    $save->gamefile_id = $request->get('gamefile_id');
                    $save->user_id = \Auth::id();
                    $save->save_data = base64_encode($data);
                    $save->slot_id = $request->get('slot');
                    $save->save();
                } else {
                    $check->save_data = base64_encode($data);
                    $check->save();
                }
            }
        }

        return redirect()->action('SavegameManagerController@show', $request->get('gamefile_id'));
    }
}
