<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GamesSavegame;

class SavegameController extends Controller
{
    public function index($gamefileid)
    {
    }

    public function show($gamefileid, $slotid)
    {
    }

    public function api_load($gamefileid)
    {
        \App\Models\GamesFile::findOrFail($gamefileid);
        $savegames = GamesSavegame::whereGamefileId($gamefileid)
            ->where('user_id', \Auth::id())->get();

        $ret = [];
        foreach ($savegames as $s) {
            $ret[$s->slot_id] = $s->save_data;
        }
        return response()->json($ret)->header('Cache-Control', 'private, no-store');
    }

    public function api_save(Request $request, $gamefileid)
    {
        \App\Models\GamesFile::findOrFail($gamefileid);
        $payload = json_decode($request->getContent(), true);
        if (!\App\Services\SavegamePayload::validBatch($payload)) {
            return response()->json(['message' => 'Invalid savegame data.'], 422);
        }

        \DB::transaction(function () use ($gamefileid, $payload) {
            foreach ($payload as $slot => $data) {
                $this->persist($gamefileid, $slot, $data);
            }
        });
        return response('', 200);
    }

    public function api_save_slot(Request $request, $gamefileid, $slot)
    {
        \App\Models\GamesFile::findOrFail($gamefileid);
        $data = $request->getContent();
        if (!\App\Services\SavegamePayload::validSlot($slot) || !\App\Services\SavegamePayload::validData($data)) {
            return response()->json(['message' => 'Invalid savegame data.'], 422);
        }
        $this->persist($gamefileid, $slot, $data);
        return response('', 200);
    }

    private function persist($gamefileid, $slot, string $data): void
    {
        GamesSavegame::updateOrCreate([
            'user_id' => \Auth::id(),
            'gamefile_id' => $gamefileid,
            'slot_id' => (int) $slot,
        ], ['save_data' => $data]);
    }
}
