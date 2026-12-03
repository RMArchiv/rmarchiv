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
use GrahamCampbell\Markdown\Facades\Markdown;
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
            'entry_kind' => 'nullable|in:review,comment',
            'msg' => 'required_unless:entry_kind,review|nullable|string|max:5000',
            'rating' => 'nullable|in:up,down,neut',
        ]);
        $type = $data['content_type'];
        $id = (int) $data['content_id'];
        $this->authorize('create', [Comment::class, $type]);
        $target = \App\Services\CommentTarget::find($type, $id);
        abort_unless($target, 404);
        $kind = $data['entry_kind'] ?? null;
        abort_if($kind === 'review' && ($type !== 'game' || !in_array($data['rating'] ?? null,['up','down'],true)
            || trim($data['msg'] ?? '') !== ''),422);
        abort_if($kind === 'comment' && !in_array($data['rating'] ?? 'neut',['neut'],true),422);
        $body = $kind === 'review' ? '' : ($data['msg'] ?? '');
        $html = $body === '' ? '' : (string) Markdown::convert($body);
        abort_if(mb_strlen($html) > 6000, 422);
        $rated = \DB::transaction(function () use ($type, $id, $target, $data, $html, $kind, $body) {
            $target->newQuery()->lockForUpdate()->findOrFail($id);
            abort_unless(\App\Services\CommentTarget::find($type, $id), 404);
            $rate = $data['rating'] ?? 'neut';
            $allowed = $rate !== 'neut' && CheckRateableHelper::checkRateable($type, $id, Auth::id());
            abort_if($kind === 'review' && !$allowed,409);
            $up = (int) ($allowed && $rate === 'up');
            $down = (int) ($allowed && $rate === 'down');
            $comment = Comment::create([
                'user_id' => Auth::id(), 'content_type' => $type, 'content_id' => $id,
                'comment_md' => $body, 'comment_html' => $html,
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
        if ($kind !== 'review' || $body !== '') {
            event(new Obyx('comment', Auth::id()));
        }
        if ($type === 'game' && $kind !== null) {
            return redirect()->to(route('games.show',$id).($kind === 'review' ? '#game-reviews' : '#game-comments'));
        }
        return redirect()->action('MsgBoxController@comment_add', [$type, $id]);
    }

    public static function hasUserRatedGame($id)
    {
        return Auth::check() && !CheckRateableHelper::checkRateable('game', $id, Auth::id());
    }
}
