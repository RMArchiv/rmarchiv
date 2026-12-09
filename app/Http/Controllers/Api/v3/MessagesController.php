<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v3;

use App\Http\Controllers\Controller;
use Cmgmyr\Messenger\Models\Thread;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MessagesController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.token');
    }

    public function threads(Request $request)
    {
        \Debugbar::disable();

        $perPage = (int) $request->query('per_page', 50);
        if ($perPage < 1) {
            $perPage = 1;
        }
        if ($perPage > 200) {
            $perPage = 200;
        }

        $threads = Thread::forUser(Auth::id())->orderBy('updated_at', 'desc')->paginate($perPage);

        return response()->json([
            'status_code' => 200,
            'message' => 'Message threads',
            'data' => $threads->items(),
            'meta' => [
                'page' => $threads->currentPage(),
                'per_page' => $threads->perPage(),
                'total' => $threads->total(),
                'last_page' => $threads->lastPage(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function thread($id)
    {
        \Debugbar::disable();

        $thread = Thread::find($id);
        if (!$thread || \Gate::denies('view', $thread)) {
            return response()->json(['status_code' => 404, 'message' => 'Thread not found.'], 404);
        }
        return response()->json([
            'status_code' => 200,
            'message' => 'Message thread',
            'data' => $thread,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function messages(Request $request, $threadId)
    {
        \Debugbar::disable();

        $thread = Thread::find($threadId);
        if (!$thread || \Gate::denies('view', $thread)) {
            return response()->json(['status_code' => 404, 'message' => 'Thread not found.'], 404);
        }
        $perPage = (int) $request->query('per_page', 50);
        if ($perPage < 1) {
            $perPage = 1;
        }
        if ($perPage > 200) {
            $perPage = 200;
        }

        $messages = $thread->messages()
            ->orderBy('created_at', 'asc')
            ->paginate($perPage);

        try {
            $bindings=app(\App\Services\HistoricalMediaBindings::class)->read();
            $items=array_map(static function ($message) use ($bindings) {
                $item=$message->toArray();
                $item['body']=\App\Services\HistoricalMessageCopy::project($message,$bindings);
                return $item;
            },$messages->items());
        } catch (\Throwable) {
            abort(503);
        }
        return response()->json([
            'status_code' => 200,
            'message' => 'Messages',
            'data' => $items,
            'meta' => [
                'page' => $messages->currentPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
                'last_page' => $messages->lastPage(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
