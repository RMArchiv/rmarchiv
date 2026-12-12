<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\LostGameSearchRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class LostGameRegisterController extends Controller
{
    public function index(Request $request, LostGameSearchRegister $register)
    {
        LostGameSearchRegister::requireEnabled();
        abort_if(array_diff(array_keys($request->query()), ['page']), 422);
        $validator = Validator::make($request->query(), [
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000'],
        ]);
        abort_if($validator->fails(), 422);
        $games = $register->searchingGames()->orderBy('games.title')->orderBy('games.id')
            ->paginate(25, ['games.id', 'games.title', 'games.subtitle'], 'page', (int) ($validator->validated()['page'] ?? 1));
        return response()->view('missing.lost-games', compact('games'))
            ->header('Cache-Control', 'private, no-store');
    }
}
