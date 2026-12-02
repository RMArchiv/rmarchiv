<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Events\Obyx;
use App\Helpers\CheckRateableHelper;
use App\Models\Comment;
use Illuminate\Http\Request;
use App\Helpers\DatabaseHelper;
use App\Models\User;
use GrahamCampbell\Markdown\Facades\Markdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{
    public function delete(Request $request, $comment_id)
    {
        $comment = Comment::findOrFail($comment_id);
        $this->authorize('moderate', $comment);
        $data = $request->validate(['reason' => 'required|string|max:5000']);
        $this->changeModeration($comment, 1, $data['reason']);
        return redirect()->back();
    }

    public function restore(Request $request, $comment_id)
    {
        $comment = Comment::findOrFail($comment_id);
        $this->authorize('moderate', $comment);
        $this->changeModeration($comment, 0, '');
        return redirect()->back();
    }

    private function changeModeration(Comment $comment, int $deleted, string $reason): void
    {
        \DB::transaction(function () use ($comment, $deleted, $reason) {
            $game = $comment->content_type === 'game'
                ? \App\Models\Game::lockForUpdate()->find($comment->content_id) : null;
            $comment->deleted = $deleted;
            $comment->delete_reason = $reason;
            $comment->save();
            if ($game) {
                DatabaseHelper::setVotesAndComments($game->id);
            }
        });
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'content_id' => 'required|integer|min:1',
            'content_type' => 'required|in:game,news,resource,event',
            'msg' => 'required|string|max:5000',
            'rating' => 'nullable|in:up,down,neut',
        ]);
        $type = $data['content_type'];
        $id = (int) $data['content_id'];
        $this->authorize('create', [Comment::class, $type]);
        $target = \App\Services\CommentTarget::find($type, $id);
        abort_unless($target, 404);
        $html = (string) Markdown::convert($data['msg']);
        abort_if(mb_strlen($html) > 6000, 422);
        $rated = \DB::transaction(function () use ($type, $id, $target, $data, $html) {
            $target->newQuery()->lockForUpdate()->findOrFail($id);
            abort_unless(\App\Services\CommentTarget::find($type, $id), 404);
            $rate = $data['rating'] ?? 'neut';
            $allowed = CheckRateableHelper::checkRateable($type, $id, Auth::id());
            $up = (int) ($allowed && $rate === 'up');
            $down = (int) ($allowed && $rate === 'down');
            $comment = Comment::create([
                'user_id' => Auth::id(), 'content_type' => $type, 'content_id' => $id,
                'comment_md' => $data['msg'], 'comment_html' => $html,
                'vote_up' => $up, 'vote_down' => $down, 'deleted' => 0, 'delete_reason' => '',
            ]);
            app(\App\Services\ContentAttachments::class)->bind($comment, Auth::user());
            if ($type === 'game') {
                DatabaseHelper::setVotesAndComments($id);
            }
            return $up || $down;
        });
        if ($rated) {
            event(new Obyx('rating', Auth::id()));
        }
        event(new Obyx('comment', Auth::id()));
        return redirect()->action('MsgBoxController@comment_add', [$type, $id]);
    }

    // Alternative function to checkRateable
    public static function hasUserRatedGame($id) {
        $ratedGame = false;
        if(Auth::check()) {
            // logical grouping of where clauses to simulate brackets
            $comments = User::whereId(Auth::id())->first()->comments()->where(
                "deleted", "=", 0)
                ->where(function (Builder $query) {
                    $query->orWhere("vote_up", "=", 1)->orWhere("vote_down", "=", 1);
                })
                ->orderBy('updated_at')->get();

            foreach ($comments as $comment) {
                if($comment->content_id == $id && $comment->content_type == "game") {
                    $ratedGame = true;
                }
            }
            return $ratedGame;
        }
        else {
            return false;
        }
    }
}
