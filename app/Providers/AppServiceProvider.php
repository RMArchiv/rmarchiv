<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // The public URL determines the scheme, not APP_ENV (Dev also uses HTTPS).
        if (parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https'
            || !$this->app->environment(['local', 'testing'])) {
            URL::forceScheme('https');
        }

        // Laravel's paginator normally uses Request::url(), which can still
        // reflect the internal HTTP hop behind the reverse proxy.
        \Illuminate\Pagination\Paginator::currentPathResolver(
            fn () => \App\Support\SiteEnvironment::canonical(request()) ?? request()->url()
        );
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        if ($this->app->environment() == 'local') {
            //$this->app->register('Iber\Generator\ModelGeneratorProvider');
        }
    }
}
