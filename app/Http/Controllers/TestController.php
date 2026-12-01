<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\PlayerFeedback;

class TestController extends Controller
{
    public function index()
    {
        return response()->json(['status' => 'ok']);
    }

    public function webhook(\Illuminate\Http\Request $request)
    {
        $secret = config('services.telegram.webhook_secret');
        $provided = $request->header('X-Telegram-Bot-Api-Secret-Token');
        abort_unless(is_string($secret) && $secret !== '' && is_string($provided) && hash_equals($secret, $provided), 403);
        // Existing handler had no processing logic. Acknowledge authenticated delivery only.
        return response()->noContent();
    }

    public function on()
    {
        $dat = PlayerFeedback::findOrFail(1);
        $dat->savegame_slot = 1;
        $dat->save();

        return view('test.onoff', ['onoff' => 'on']);
    }

    public function off()
    {
        $dat = PlayerFeedback::findOrFail(1);
        $dat->savegame_slot = 0;
        $dat->save();

        return view('test.onoff', ['onoff' => 'off']);
    }

    public function onoff()
    {
        $dat = PlayerFeedback::findOrFail(1);

        return $dat->savegame_slot;
    }
}
