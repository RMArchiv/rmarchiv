<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        \App\Models\Event::class => \App\Policies\EventPolicy::class,
        \App\Models\User::class => \App\Policies\UserPolicy::class,
        \Cmgmyr\Messenger\Models\Thread::class => \App\Policies\MessengerThreadPolicy::class,
        \App\Models\News::class => \App\Policies\NewsPolicy::class,
        \App\Models\Resource::class => \App\Policies\ResourcePolicy::class,
        \App\Models\GamesCoupdecoeur::class => \App\Policies\GamesCoupdecoeurPolicy::class,
        \App\Models\Comment::class => \App\Policies\CommentPolicy::class,
        \App\Models\BoardCat::class => \App\Policies\BoardCatPolicy::class,
        \App\Models\BoardThread::class => \App\Policies\BoardThreadPolicy::class,
        \App\Models\BoardPost::class => \App\Policies\BoardPostPolicy::class,
        \App\Models\UserReport::class => \App\Policies\UserReportPolicy::class,
        \App\Models\GamesSavegame::class => \App\Policies\GamesSavegamePolicy::class,
        \App\Models\UserList::class => \App\Policies\UserListPolicy::class,
        \App\Models\UserGameState::class => \App\Policies\UserGameStatePolicy::class,
        \App\Models\Game::class => \App\Policies\GamePolicy::class,
        \App\Models\Developer::class => \App\Policies\DeveloperPolicy::class,
        \App\Models\GamesFile::class => \App\Policies\GamesFilePolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        \Illuminate\Support\Facades\Gate::define('manage-aliases',
            fn (\App\Models\User $user) => !$user->isBanned() && $user->hasPermission('admin-games'));

        \Illuminate\Support\Facades\Gate::define('manage-genre-taxonomy',
            fn (\App\Models\User $user) => !$user->isBanned() && $user->hasPermission('admin-games'));

        // Keep the public guard alias (web) while separating the underlying
        // remember-me cookie and session key on the development installation.
        \Illuminate\Support\Facades\Auth::extend('isolated-session',
            fn ($app, $name, $config) => $app['auth']->createSessionDriver($name.'-dev', $config));
    }
}
