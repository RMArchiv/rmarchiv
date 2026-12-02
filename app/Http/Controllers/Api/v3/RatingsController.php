<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v3;

use App\Events\Obyx;
use App\Helpers\CheckRateableHelper;
use App\Helpers\DatabaseHelper;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Game;
use GrahamCampbell\Markdown\Facades\Markdown;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RatingsController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.token');
    }

    public function store(Request $request, $gameId)
    {
        \Debugbar::disable();

        $game = Game::visibleTo(Auth::user())->whereId($gameId)->first();
        if (! $game) {
            return response()->json([
                'status_code' => 404,
                'message' => 'Game not found',
            ], 404);
        }

        $rating = $request->input('rating');
        if (! in_array($rating, ['up', 'down'], true)) {
            return response()->json([
                'status_code' => 422,
                'message' => 'Invalid rating. Use "up" or "down".',
            ], 422);
        }

        if (\Gate::denies('create', [Comment::class, 'game'])) {
            return response()->json(['status_code' => 403, 'message' => 'Not allowed to rate.'], 403);
        }
        $validator = \Validator::make($request->all(), ['comment' => 'nullable|string|max:5000']);
        if ($validator->fails()) {
            return response()->json(['status_code' => 422, 'message' => 'Invalid comment.'], 422);
        }
        $commentText = $request->input('comment') ?? '';
        $html = $commentText !== '' ? (string) Markdown::convert($commentText) : '';
        if (mb_strlen($html) > 6000) {
            return response()->json(['status_code' => 422, 'message' => 'Rendered comment too long.'], 422);
        }
        $saved = \DB::transaction(function () use ($gameId, $rating, $commentText, $html) {
            if (!Game::visibleTo(Auth::user())->lockForUpdate()->find($gameId) || !CheckRateableHelper::checkRateable('game', $gameId, Auth::id())) {
                return false;
            }
            Comment::create([
                'user_id' => Auth::id(), 'content_id' => $gameId, 'content_type' => 'game',
                'comment_md' => $commentText, 'comment_html' => $html,
                'vote_up' => (int) ($rating === 'up'), 'vote_down' => (int) ($rating === 'down'),
                'deleted' => 0, 'delete_reason' => '',
            ]);
            DatabaseHelper::setVotesAndComments($gameId);
            return true;
        });
        if (!$saved) {
            return response()->json(['status_code' => 409, 'message' => 'Rating unavailable or already submitted.'], 409);
        }
        event(new Obyx('rating', Auth::id()));

        $game->refresh();

        return response()->json([
            'status_code' => 201,
            'message' => 'Rating submitted',
            'data' => [
                'game_id' => $gameId,
                'rating' => $rating,
                'votes' => [
                    'up' => (int) ($game->voteup ?? 0),
                    'down' => (int) ($game->votedown ?? 0),
                    'avg' => (float) ($game->avg ?? 0),
                ],
            ],
        ], 201);
    }
}
