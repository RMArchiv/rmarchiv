<?php

namespace App\Http\Controllers;

use App\Models\User;
use Cmgmyr\Messenger\Models\Thread;
use Cmgmyr\Messenger\Models\Message;
use Cmgmyr\Messenger\Models\Participant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MessagesController extends Controller
{
    public function index()
    {
        $currentUserId = Auth::id();
        $threads = Thread::forUser($currentUserId)->latest('updated_at')->paginate(25);
        $users = User::where('id', '!=', $currentUserId)->get();
        return response()->view('messenger.index', compact('threads', 'currentUserId', 'users'))->header('Cache-Control', 'private, no-store');
    }

    private function recipientRules(bool $required): array
    {
        return [
            'recipients' => [$required ? 'required' : 'sometimes', 'array', ...($required ? ['min:1'] : []), 'max:50'],
            'recipients.*' => ['integer', 'distinct', Rule::notIn([Auth::id()]),
                Rule::exists('users', 'id')->whereNull('banned_at')],
        ];
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'preselect' => 'sometimes|array|max:50',
            'preselect.*' => ['integer', 'distinct', Rule::notIn([Auth::id()]), Rule::exists('users', 'id')->whereNull('banned_at')],
        ]);
        $preselect = User::whereIn('id', $data['preselect'] ?? [])->get();
        $users = User::where('id', '!=', Auth::id())->whereNull('banned_at')->orderBy('name')->get();
        $threads = Thread::forUser(Auth::id())->latest('updated_at')->paginate(25);
        $latestParticipantIds = [];
        foreach ($threads as $thread) {
            $latestParticipantIds = array_merge($latestParticipantIds, $thread->participantsUserIds(Auth::id()));
        }
        $latestUsers = $users->whereIn('id', $latestParticipantIds)->take(4);
        $users = $users->whereNotIn('id', $latestParticipantIds);
        return response()->view('messenger.create', compact('users', 'latestUsers', 'preselect'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:255',
            'msg' => 'required|string|max:10000',
            ...$this->recipientRules(true),
        ]);
        DB::transaction(function () use ($data) {
            $thread = Thread::create(['subject' => $data['subject']]);
            $message = Message::create(['thread_id' => $thread->id, 'user_id' => Auth::id(), 'body' => $data['msg']]);
            app(\App\Services\MessageAttachments::class)->bind($message, Auth::user());
            Participant::create(['thread_id' => $thread->id, 'user_id' => Auth::id(), 'last_read' => now()]);
            $thread->addParticipant($data['recipients']);
        });
        return redirect('messages');
    }

    public function show(Request $request, $id)
    {
        $thread = Thread::findOrFail($id);
        abort_unless(\Gate::allows('view', $thread), 404);
        $userId = Auth::id();
        $users = User::whereNotIn('id', $thread->participantsUserIds($userId))->whereNull('banned_at')->orderBy('name')->get();
        $messages = $thread->messages()->with('user')->orderBy('created_at')->orderBy('id')->paginate(25);
        if (!$request->query('page')) {
            return redirect('messages/'.$id.'?page='.$messages->lastPage());
        }
        if ($request->isMethod('GET') && $messages->isNotEmpty()) {
            $thread->markAsRead($userId);
        }
        $preselect = [];
        try {
            $bindings=app(\App\Services\HistoricalMediaBindings::class)->read();
            $messageBodies=[];
            foreach ($messages as $message) {
                $messageBodies[$message->id]=\App\Services\HistoricalMessageCopy::project($message,$bindings);
            }
        } catch (\Throwable) {
            abort(503);
        }
        return response()->view('messenger.show', compact('thread', 'users', 'messages', 'preselect', 'messageBodies'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, $id)
    {
        $thread = Thread::findOrFail($id);
        abort_unless(\Gate::allows('reply', $thread), 404);
        $data = $request->validate([
            'msg' => 'required|string|max:10000',
            ...$this->recipientRules(false),
        ]);
        DB::transaction(function () use ($id, $data) {
            $thread = Thread::lockForUpdate()->findOrFail($id);
            abort_unless(\Gate::allows('reply', $thread), 404);
            $thread->activateAllParticipants();
            $message = Message::create(['thread_id' => $thread->id, 'user_id' => Auth::id(), 'body' => $data['msg']]);
            app(\App\Services\MessageAttachments::class)->bind($message, Auth::user());
            $thread->markAsRead(Auth::id());
            $thread->addParticipant(array_values(array_diff($data['recipients'] ?? [], $thread->participantsUserIds())));
        });
        return redirect('messages/'.$id);
    }
}
