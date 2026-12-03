<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;

class UserBanController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:admin-user');
    }

    public function show($userid)
    {
        $user = User::findOrFail($userid);
        $this->authorize('moderate', $user);
        return view('users.ban.show', [
            'user' => $user,
            'ban' => $user->isBanned() ? $user->bans()->latest()->orderByDesc('id')->first() : null,
        ]);
    }

    public function ban(Request $request, $userid)
    {
        $user = User::findOrFail($userid);
        $this->authorize('moderate', $user);
        $data = $request->validate(['banreason' => 'required|string|max:1000']);
        $duration = array_values(array_filter(['forever', 'aday', 'aweek', 'amonth'], fn ($key) => $request->has($key)));
        if ($request->has('duration')) {
            $request->validate(['duration' => 'required|string|in:forever,aday,aweek,amonth']);
            $duration[] = $request->input('duration');
        }
        if (count($duration) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['duration' => __('user_pages_ui.duration_error')]);
        }
        $expires = match ($duration[0]) {
            'forever' => null,
            'aday' => now()->addDay(),
            'aweek' => now()->addWeek(),
            'amonth' => now()->addMonth(),
        };
        \DB::transaction(function () use ($user, $data, $expires) {
            $target = User::lockForUpdate()->findOrFail($user->id);
            $this->authorize('moderate', $target);
            abort_if($target->isBanned(), 409);
            $target->ban(['comment' => $data['banreason'], 'expired_at' => $expires]);
        });
        return redirect(action('UserBanController@show', $userid))->with('status', __('user_pages_ui.banned_success'));
    }

    public function unban(Request $request, $userid)
    {
        $user = User::findOrFail($userid);
        $this->authorize('moderate', $user);
        \DB::transaction(function () use ($user) {
            $target = User::lockForUpdate()->findOrFail($user->id);
            $this->authorize('moderate', $target);
            $target->unban();
            // The library clears the flag through Ban deletion observers; old accounts
            // may have only the flag and no associated Ban record.
            $target->refresh();
            if ($target->isBanned() && !$target->bans()->exists()) {
                $target->unsetBannedFlag()->save();
            }
        });
        return redirect(action('UserBanController@show', $userid))->with('status', __('user_pages_ui.unbanned_success'));
    }
}
