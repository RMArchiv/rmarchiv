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
        $this->app->make(\Dingo\Api\Contract\Debug\ExceptionHandler::class)
            ->register(function (\Illuminate\Auth\Access\AuthorizationException $exception) {
                $status = $exception->hasStatus() ? $exception->status() : 403;
                return response()->json([
                    'message' => \Symfony\Component\HttpFoundation\Response::$statusTexts[$status] ?? 'Forbidden',
                    'status_code' => $status,
                ], $status, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
            });
        $this->app->make(\Dingo\Api\Contract\Debug\ExceptionHandler::class)
            ->register(function (\Illuminate\Auth\AuthenticationException $exception) {
                $request = request();
                $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
                if ($request->expectsJson() || $request->is('api', 'api/*')) {
                    return response()->json(['message' => 'Unauthenticated.', 'status_code' => 401], 401, $headers);
                }
                return redirect()->guest('login')->withHeaders($headers);
            });
        // Dingo may have installed its handler for an earlier API request.
        // Match Laravel's CSRF status without exposing the token or request.
        $this->app->make(\Dingo\Api\Contract\Debug\ExceptionHandler::class)
            ->register(function (\Illuminate\Session\TokenMismatchException $exception) {
                $headers = ['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow','Referrer-Policy'=>'no-referrer'];
                if (request()->expectsJson() || request()->is('api','api/*')) {
                    return response()->json(['message'=>'Page Expired','status_code'=>419],419,$headers);
                }
                return response()->view('errors.419',[],419,$headers);
            });
        $this->app->make(\Dingo\Api\Contract\Debug\ExceptionHandler::class)
            ->register(function (\Throwable $exception) {
                if (config('app.debug', false)
                    || $exception instanceof \Illuminate\Validation\ValidationException
                    || $exception instanceof \Illuminate\Auth\AuthenticationException
                    || $exception instanceof \Illuminate\Auth\Access\AuthorizationException
                    || $exception instanceof \Illuminate\Session\TokenMismatchException) {
                    return null;
                }

                $isHttpException = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
                $status = $isHttpException ? $exception->getStatusCode() : 500;
                if ($status < 500) {
                    return null;
                }

                report($exception);
                $message = $isHttpException && trim($exception->getMessage()) !== ''
                    ? $exception->getMessage()
                    : 'Internal Server Error';

                return response()->json([
                    'message' => $message,
                    'status_code' => $status,
                ], $status, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
            });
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
