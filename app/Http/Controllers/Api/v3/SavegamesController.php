<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v3;

use App\Http\Controllers\Controller;
use App\Models\GamesFile;
use App\Models\GamesSavegame;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SavegamesController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.token');
    }

    public function index($gamefileId)
    {
        \Debugbar::disable();

        $gamefile = GamesFile::whereId($gamefileId)->first();
        if (! $gamefile) {
            return response()->json([
                'status_code' => 404,
                'message' => 'Gamefile not found',
            ], 404);
        }

        $savegames = GamesSavegame::whereGamefileId($gamefileId)
            ->where('user_id', '=', Auth::id())
            ->get();

        $data = [];
        foreach ($savegames as $savegame) {
            $data[(string) $savegame->slot_id] = $savegame->save_data;
        }

        return response()->json([
            'status_code' => 200,
            'message' => 'Savegames',
            'data' => $data,
        ]);
    }

    public function store(Request $request, $gamefileId)
    {
        \Debugbar::disable();

        $gamefile = GamesFile::whereId($gamefileId)->first();
        if (! $gamefile) {
            return response()->json([
                'status_code' => 404,
                'message' => 'Gamefile not found',
            ], 404);
        }

        $payload = $request->json()->all();
        if (isset($payload['slots']) && is_array($payload['slots'])) {
            $slots = $payload['slots'];
        } elseif (is_array($payload) && count($payload) > 0) {
            $slots = $payload;
        } else {
            $raw = $request->getContent();
            $decoded = json_decode($raw, true);
            $slots = is_array($decoded) ? $decoded : [];
        }

        if (!\App\Services\SavegamePayload::validBatch($slots)) {
            return response()->json([
                'status_code' => 422,
                'message' => 'Invalid savegame data.',
            ], 422);
        }

        $savedCount=app(\App\Services\SavegameWrites::class)->store(Auth::user(),(int)$gamefileId,$slots);

        return response()->json([
            'status_code' => 200,
            'message' => 'Savegames stored',
            'data' => [
                'saved' => $savedCount,
            ],
        ]);
    }

    public function storeSlot(Request $request, $gamefileId, $slotId)
    {
        \Debugbar::disable();

        $gamefile = GamesFile::whereId($gamefileId)->first();
        if (! $gamefile) {
            return response()->json([
                'status_code' => 404,
                'message' => 'Gamefile not found',
            ], 404);
        }

        $saveData = $request->input('save_data');
        if ($saveData === null) {
            $saveData = $request->getContent();
        }

        if (!\App\Services\SavegamePayload::validSlot($slotId) || !\App\Services\SavegamePayload::validData($saveData)) {
            return response()->json([
                'status_code' => 422,
                'message' => 'Invalid savegame data.',
            ], 422);
        }

        app(\App\Services\SavegameWrites::class)->store(Auth::user(),(int)$gamefileId,[(int)$slotId=>$saveData]);

        return response()->json([
            'status_code' => 200,
            'message' => 'Savegame stored',
            'data' => [
                'slot_id' => (int) $slotId,
            ],
        ]);
    }
}
