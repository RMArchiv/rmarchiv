<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventSetting;
use App\Models\EventUserRegistered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class EventController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Event::class);
        $events = Event::with('settings')->withCount('users_registered')
            ->withExists(['users_registered as viewer_registered' => fn ($q) => $q->where('user_id', \Auth::id())])
            ->orderByDesc('start_date')->get();
        return view('events.index', [
            'active' => $events->reject(fn (Event $event) => $event->phase() === 'past')->sortBy('start_date'),
            'past' => $events->filter(fn (Event $event) => $event->phase() === 'past'),
        ]);
    }

    public function show($id)
    {
        $event = Event::with(['settings', 'user:id,name', 'comments' => fn ($q) => $q->where('deleted', 0)->orderBy('created_at')])
            ->withCount('users_registered')->findOrFail($id);
        $this->authorize('view', $event);
        abort_unless($event->settings, 404);
        return view('events.show', ['event' => $event, 'reg_user' => $event->users_registered()->where('user_id', \Auth::id())->get()]);
    }

    public function create()
    {
        $this->authorize('create', Event::class);
        return view('events.create');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255', 'desc' => 'required|string|max:9999',
            'start' => 'required|date', 'end' => 'required|date|after_or_equal:start',
            'slots' => 'required|integer|min:0|max:100000',
            'price' => 'required|numeric|min:0|max:100000',
            'reg_allowed' => 'sometimes|in:on,1,0',
            'reg_start' => 'required|date',
            'reg_end' => 'required|date|after_or_equal:reg_start|before_or_equal:end',
        ]);
    }

    private function saveEvent(Event $event, array $data): Event
    {
        return DB::transaction(function () use ($event, $data) {
            if ($event->exists) {
                $event = Event::lockForUpdate()->findOrFail($event->id);
                $this->authorize('update', $event);
            }
            $event->fill([
                'title' => $data['title'], 'description' => $data['desc'],
                'start_date' => Carbon::parse($data['start']), 'end_date' => Carbon::parse($data['end']),
            ]);
            $event->save();
            app(\App\Services\ContentAttachments::class)->bind($event, \Auth::user());
            abort_if($data['slots'] > 0 && $event->users_registered()->count() > $data['slots'], 422);
            EventSetting::updateOrCreate(['event_id' => $event->id], [
                'slots' => $data['slots'], 'reg_price' => $data['price'],
                'reg_start_date' => Carbon::parse($data['reg_start'])->startOfDay(),
                'reg_end_date' => Carbon::parse($data['reg_end'])->endOfDay(),
                'reg_allowed' => in_array($data['reg_allowed'] ?? null, ['on', '1', 1], true) ? 1 : 0,
            ]);
            return $event;
        });
    }

    public function store(Request $request)
    {
        $this->authorize('create', Event::class);
        $event = $this->saveEvent(new Event(['user_id' => \Auth::id()]), $this->validated($request));
        return redirect()->action('EventController@show', [$event->id]);
    }

    public function edit($id)
    {
        $event = Event::with('settings')->findOrFail($id);
        $this->authorize('update', $event);
        abort_unless($event->settings, 404);
        return view('events.edit', ['event' => $event]);
    }

    public function update(Request $request, $id)
    {
        $event = Event::findOrFail($id);
        $this->authorize('update', $event);
        $this->saveEvent($event, $this->validated($request));
        return redirect()->action('EventController@show', $id);
    }

    public function register($eventid)
    {
        $event = Event::with('settings')->withCount('users_registered')->findOrFail($eventid);
        $this->authorize('register', $event);
        abort_unless($event->settings, 404);
        return view('events.register', ['event' => $event, 'reg_user' => $event->users_registered()->where('user_id', \Auth::id())->get()]);
    }

    public function register_store($eventid)
    {
        DB::transaction(function () use ($eventid) {
            $event = Event::lockForUpdate()->findOrFail($eventid);
            $this->authorize('register', $event);
            if ($event->users_registered()->where('user_id', \Auth::id())->exists()) {
                return;
            }
            abort_unless($event->registrationOpen(), 409);
            EventUserRegistered::create([
                'event_id' => $event->id, 'user_id' => \Auth::id(),
                'reg_price_payed' => 0, 'reg_state' => 0,
            ]);
        });
        return redirect()->action('EventController@show', $eventid);
    }
}
