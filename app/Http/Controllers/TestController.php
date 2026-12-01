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
        $this->ensureIsolatedTest();
        $dat = PlayerFeedback::findOrFail(1);
        $dat->savegame_slot = 1;
        $dat->save();

        return response()->view('test.onoff', ['onoff' => 'on'])->header('Cache-Control', 'private, no-store');
    }

    public function off()
    {
        $this->ensureIsolatedTest();
        $dat = PlayerFeedback::findOrFail(1);
        $dat->savegame_slot = 0;
        $dat->save();

        return response()->view('test.onoff', ['onoff' => 'off'])->header('Cache-Control', 'private, no-store');
    }

    public function onoff()
    {
        $this->ensureIsolatedTest();
        $dat = PlayerFeedback::findOrFail(1);

        return response((string) $dat->savegame_slot)->header('Cache-Control', 'private, no-store');
    }

    private function ensureIsolatedTest(): void
    {
        // Historical debug controls operate on a fixture row, never on a deployed database.
        abort_unless(app()->environment('testing')
            && getenv('RMARCHIV_TEST_ISOLATED') === '1'
            && config('database.default') === 'mysql'
            && in_array(config('database.connections.mysql.host'), ['rmarchiv-test-db', '127.0.0.1'], true)
            && config('database.connections.mysql.database') === 'rmarchiv_test'
            && config('database.connections.mysql.username') === 'rmarchiv_test', 404);
    }
}
