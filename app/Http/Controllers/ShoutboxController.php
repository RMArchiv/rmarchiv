<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Events\Obyx;
use App\Models\Shoutbox;
use Illuminate\Http\Request;

class ShoutboxController extends Controller
{
    public function store(Request $request)
    {
        abort_unless(\Auth::user()?->hasPermission('create-shoutbox') && !\Auth::user()->isBanned(), 403);
        $this->validate($request, [
            'shout' => 'required|string|max:300',
        ]);

        $html = (string) \Markdown::convert($request->input('shout'));
        abort_if(mb_strlen($html) > 1024, 422);
        \DB::table('shoutbox')
            ->insert([
                'shout_md'   => $request->get('shout'),
                'shout_html' => $html,
                'user_id'    => \Auth::id(),
                'created_at' => Carbon::now(),
            ]);

        event(new Obyx('shoutbox', \Auth::id()));

        return redirect()->route('home');
    }

    public function index()
    {
        $shoutbox = Shoutbox::with('user')->orderBy('created_at', 'desc')->paginate(25);

        return view('shoutbox.index', [
            'shoutbox' => $shoutbox,
        ]);
    }
}
