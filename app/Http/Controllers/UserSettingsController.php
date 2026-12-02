<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserSettingsController extends Controller
{
    public const WIDGETS = [
        'disable_widget_msg', 'disable_widget_cdc', 'disable_widget_gamesreleased',
        'disable_widget_gamesadded', 'disable_widget_topmonth', 'disable_widget_alltimetop',
        'disable_widget_news', 'disable_widget_board', 'disable_widget_shoutbox',
        'disable_widget_search', 'disable_widget_tags', 'disable_widget_stats',
        'disable_widget_obyx', 'disable_widget_comments',
    ];

    // Only active sections appear in the settings UI. Legacy preferences remain stored.
    public const HOME_SECTIONS = [
        'disable_widget_cdc', 'disable_widget_gamesadded', 'disable_widget_gamesreleased',
        'disable_widget_alltimetop', 'disable_widget_news', 'disable_widget_board',
        'disable_widget_stats', 'disable_widget_shoutbox',
    ];

    private function settings(): UserSetting
    {
        return UserSetting::whereUserId(Auth::id())->firstOrFail();
    }

    public function index()
    {
        return view('auth.settings', ['settings' => $this->settings()]);
    }

    public function store_rowsPerPage(Request $request)
    {
        $allowed = [1, 5, 10, 15, 20, 25, 50, 100, 9999];
        $data = $request->validate([
            'row_dev' => ['required', 'integer', Rule::in($allowed)],
            'row_games' => ['required', 'integer', Rule::in($allowed)],
        ]);
        $set = $this->settings();
        $set->rows_per_page_games = $data['row_games'];
        $set->rows_per_page_developer = $data['row_dev'];
        $set->save();
        return redirect()->route('user-settings');
    }

    public function change_username(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'usernameold' => ['required', 'string', Rule::in([$user->name])],
            'usernamenew' => ['required', 'string', 'max:255', Rule::unique('users', 'name')->ignore($user->id)],
        ]);
        $user->name = $data['usernamenew'];
        $user->save();
        return redirect()->route('user-settings');
    }

    public function store_password(Request $request)
    {
        $data = $request->validate([
            'passwordold' => 'required|string',
            'password1' => 'required|string|min:8|max:72',
            'password2' => 'required|string|same:password1',
        ]);
        if (strlen($data['password1']) > 72) {
            return redirect()->route('user-settings')->withErrors(['password1' => __('validation.max.string', ['attribute' => 'password', 'max' => 72])]);
        }
        $user = Auth::user();
        if (!Hash::check($data['passwordold'], $user->password)) {
            return redirect()->route('user-settings')->withErrors(['passwordold' => __('auth.failed')]);
        }
        $user->password = Hash::make($data['password1']);
        $user->save();
        $request->session()->regenerate();
        return redirect()->route('user-settings');
    }

    public function change_setting($setting, $value)
    {
        abort_unless(in_array($setting, self::WIDGETS, true), 403);
        abort_unless(in_array((string) $value, ['0', '1'], true), 422);
        $set = $this->settings();
        $set->{$setting} = (int) $value;
        $set->save();
        Auth::user()->unsetRelation('settings');
        return redirect()->route('user-settings');
    }

    public function change_nsfw(Request $request)
    {
        $data = $request->validate(['show_nsfw' => 'required|boolean']);
        $settings = $this->settings();
        $settings->show_nsfw = (bool) $data['show_nsfw'];
        $settings->save();
        $request->user()->unsetRelation('settings');

        return redirect()->route('user-settings')->with('visibility_saved', true);
    }

    public function change_language(Request $request)
    {
        $data = $request->validate(['language' => 'required|in:de,en,es']);
        $set = $this->settings();
        $set->language = $data['language'];
        $set->save();
        return redirect()->route('user-settings');
    }

    public function change_download_template(Request $request)
    {
        $data = $request->validate(['download_template' => 'nullable|string|max:255']);
        $set = $this->settings();
        $set->download_template = $data['download_template'] ?? '';
        $set->save();
        return redirect()->route('user-settings');
    }
}
