<?php

namespace App\Http\Controllers;

use App\Models\User;

class UserPagesController extends Controller
{
    public function show_comments($user_id)
    {
        $user = User::findOrFail($user_id);
        $comments = $user->comments()->publicProfileVisible()
            ->with(['game', 'news', 'resource'])->latest()->orderByDesc('id')->paginate(25);

        return view('users.pages.comments', compact('user', 'comments'));
    }
}
