<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Class UserCreditsController.
 */
class UserCreditsController extends Controller
{
    /**
     * Store usercredits to the database.
     *
     * @param Request $request
     * @param $id - game_id
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request, $id)
    {
        $game = \App\Models\Game::findOrFail($id);
        $this->authorize('update', $game);
        $data = $request->validate([
            'user' => 'required|string|exists:users,name',
            'credit' => 'required|integer|exists:user_credit_types,id',
        ]);
        $user = User::whereName($data['user'])->firstOrFail();
        $identity = ['user_id' => $user->id, 'game_id' => $game->id, 'credit_type_id' => $data['credit']];
        if (!\DB::table('user_credits')->where($identity)->exists()) {
            \DB::table('user_credits')->insert([...$identity, 'created_at' => Carbon::now()]);
        }
        return redirect()->action('GameController@edit', [$id]);
    }

    public function destroy($id, $credit_id)
    {
        $this->authorize('update', \App\Models\Game::findOrFail($id));
        $deleted = \DB::table('user_credits')->where('game_id', $id)->where('id', $credit_id)->delete();
        abort_unless($deleted === 1, 404);
        return redirect()->action('GameController@edit', [$id]);
    }
}
