<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v3;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use GrahamCampbell\Markdown\Facades\Markdown;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentsController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.token')->only(['store']);
    }

    public function index(Request $request)
    {
        \Debugbar::disable();

        $validator = \Validator::make($request->query(), [
            'type' => 'required|in:game,news,resource,event', 'id' => 'required|integer|min:1',
        ]);
        if ($validator->fails()) {
            return response()->json(['status_code' => 422, 'message' => 'Invalid comment target.'], 422);
        }
        $type = $request->query('type');
        $contentId = (int) $request->query('id');
        if (!\App\Services\CommentTarget::find($type, $contentId, true)) {
            return response()->json(['status_code' => 404, 'message' => 'Content not found.'], 404);
        }

        $comments = Comment::where('content_type', '=', $type)
            ->where('content_id', '=', $contentId)
            ->where('deleted', '=', 0)
            ->with('user')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function (Comment $comment) {
                return [
                    'id' => $comment->id,
                    'user' => $comment->user ? [
                        'id' => $comment->user->id,
                        'name' => $comment->user->name,
                    ] : null,
                    'comment_md' => $comment->comment_md,
                    'comment_html' => \App\Helpers\InlineBoxHelper::markdownHtml($comment->comment_md, $comment->comment_html),
                    'vote_up' => (int) $comment->vote_up,
                    'vote_down' => (int) $comment->vote_down,
                    'created_at' => $comment->created_at,
                ];
            });

        return response()->json([
            'status_code' => 200,
            'message' => 'Comments',
            'data' => $comments,
        ]);
    }

    public function store(Request $request)
    {
        \Debugbar::disable();

        $validator = \Validator::make($request->all(), [
            'type' => 'required|in:game,news,resource,event', 'id' => 'required|integer|min:1',
            'comment' => 'required|string|max:5000',
        ]);
        if ($validator->fails()) {
            return response()->json(['status_code' => 422, 'message' => 'Invalid comment.'], 422);
        }
        $type = $request->input('type');
        $contentId = (int) $request->input('id');
        if (\Gate::denies('create', [Comment::class, $type])) {
            return response()->json(['status_code' => 403, 'message' => 'Not allowed to comment.'], 403);
        }
        $target = \App\Services\CommentTarget::find($type, $contentId, true);
        if (!$target) {
            return response()->json(['status_code' => 404, 'message' => 'Content not found.'], 404);
        }
        $html = (string) Markdown::convert($request->input('comment'));
        if (mb_strlen($html) > 6000) {
            return response()->json(['status_code' => 422, 'message' => 'Rendered comment too long.'], 422);
        }
        $comment = \DB::transaction(function () use ($target, $type, $contentId, $request, $html) {
            $target->newQuery()->lockForUpdate()->findOrFail($contentId);
            abort_unless(\App\Services\CommentTarget::find($type, $contentId, true), 404);
            $comment = Comment::create([
                'user_id' => Auth::id(), 'content_type' => $type, 'content_id' => $contentId,
                'comment_md' => $request->input('comment'), 'comment_html' => $html,
                'vote_up' => 0, 'vote_down' => 0, 'deleted' => 0, 'delete_reason' => '',
            ]);
            app(\App\Services\ContentAttachments::class)->bind($comment, Auth::user());
            if ($type === 'game') {
                \App\Helpers\DatabaseHelper::setVotesAndComments($contentId);
            }
            return $comment;
        });

        return response()->json([
            'status_code' => 201,
            'message' => 'Comment added',
            'data' => [
                'id' => $comment->id,
            ],
        ], 201);
    }
}
