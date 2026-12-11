<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Exceptions;

use Throwable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that should not be reported.
     *
     * @var array
     */
    protected $dontFlash = ['current_password', 'password', 'password_confirmation', 'passwordold', 'password1', 'password2', 'registration_code', 'captcha'];

    protected $dontReport = [
        \Illuminate\Auth\AuthenticationException::class,
        \Illuminate\Auth\Access\AuthorizationException::class,
        \Symfony\Component\HttpKernel\Exception\HttpException::class,
        \Illuminate\Database\Eloquent\ModelNotFoundException::class,
        \Illuminate\Session\TokenMismatchException::class,
        \Illuminate\Validation\ValidationException::class,
    ];

    /**
     * Report or log an exception.
     *
     * This is a great spot to send exceptions to Sentry, Bugsnag, etc.
     *
     * @param \Exception $exception
     *
     * @return void
     */
    public function report(Throwable $exception): void
    {
        // Restricted delivery may carry an access code or operator password.
        // Never send request context or exception arguments to log/APM sinks.
        if (app()->bound('request') && (request()->is('privacy-delivery','privacy-delivery/*','user_settings/backup','user_settings/backup/*','tako/downlbla')
            || \App\Support\ResourceFavoriteVisibility::privateResponse(request()))) return;
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Exception               $exception
     *
     * @return \Illuminate\Http\Response
     */
    public function render($request, Throwable $exception): SymfonyResponse
    {
        if (\App\Support\ResourceFavoriteVisibility::privateResponse($request)) {
            // No reflected request values or debug traces on private candidate routes.
            $status=$exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getStatusCode() : 503;
            if ($exception instanceof AuthenticationException) $status=401;
            if ($exception instanceof \Illuminate\Auth\Access\AuthorizationException) $status=403;
            if ($exception instanceof \Illuminate\Session\TokenMismatchException) $status=419;
            if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) $status=404;
            if ($exception instanceof \Illuminate\Validation\ValidationException) $status=422;
            $collection=$request->is('library/resource-collections','library/resource-collections/*');
            $message=$collection ? 'Resource collections request rejected.' : 'Resource favorites request rejected.';
            $favorite=$request->is('library/resource-favorites','library/resource-favorites/*');
            if (($collection || $favorite) && !$request->expectsJson() && $request->acceptsHtml()) {
                // CSRF and method errors may occur before the locale middleware.
                // Do not load an account, session values or DB rows to render an error.
                $previous=app()->getLocale();
                $locale=in_array($previous,['de','en','es'],true)?$previous:'en';
                if (in_array($status,[401,405,419,429],true) && $request->headers->has('Accept-Language')) {
                    $locale=$request->getPreferredLanguage(['de','en','es'])??$locale;
                }
                try {
                    app()->setLocale($locale);
                    $response=response()->view('resources.private-error',['status'=>$status,'collection'=>$collection],$status);
                } finally {app()->setLocale($previous);}
            } else {
                $response=response()->json(['message'=>$message],$status);
            }
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                foreach ($exception->getHeaders() as $name=>$value) {
                    if (in_array(strtolower($name),['retry-after','allow','x-ratelimit-limit','x-ratelimit-remaining','x-ratelimit-reset'],true)) {
                        $response->headers->set($name,$value);
                    }
                }
            }
            \App\Support\SearchResponsePrivacy::apply($response);
            return $response;
        }
        if ($request->is('tako/downlbla')) {
            $status=$exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getStatusCode() : 503;
            if ($exception instanceof \Illuminate\Validation\ValidationException) $status=422;
            if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) $status=404;
            if ($exception instanceof AuthenticationException || $exception instanceof \Illuminate\Auth\Access\AuthorizationException) $status=403;
            $response=response()->json(['message'=>'Backup request rejected.'],$status)
                ->header('Cache-Control','private, no-store')
                ->header('Referrer-Policy','no-referrer')
                ->header('X-Robots-Tag','noindex, nofollow');
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                foreach ($exception->getHeaders() as $name=>$value) {
                    if (in_array(strtolower($name),['retry-after','allow','x-ratelimit-limit','x-ratelimit-remaining','x-ratelimit-reset'],true)) {
                        $response->headers->set($name,$value);
                    }
                }
            }
            return $response;
        }
        if ($request->is('user_settings/backup','user_settings/backup/*')) {
            $status=$exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getStatusCode() : 503;
            if ($exception instanceof \Illuminate\Session\TokenMismatchException) $status=419;
            if ($exception instanceof AuthenticationException || $exception instanceof \Illuminate\Auth\Access\AuthorizationException) $status=403;
            if ($exception instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) $status=404;
            return \App\Http\Middleware\PrivacyDeliveryHeaders::apply(
                response()->view('auth.backup-token',['stage'=>'failed'],$status)
            );
        }
        if ($request->is('privacy-delivery','privacy-delivery/*')) {
            // No debug traces, reflected input, old form values, or generic
            // authentication redirects for this narrowly scoped surface.
            $status=$exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                ? $exception->getStatusCode() : 503;
            if ($exception instanceof \Illuminate\Session\TokenMismatchException) $status=419;
            if ($exception instanceof AuthenticationException || $exception instanceof \Illuminate\Auth\Access\AuthorizationException) $status=403;
            $response=response()->view('privacy.delivery',['stage'=>'login','failed'=>true],$status);
            return \App\Http\Middleware\PrivacyDeliveryHeaders::apply($response);
        }
        if (!$request->expectsJson() && $exception instanceof NotFoundHttpException) {
            $response = response()->view('errors.404', [], 404);
            if (($exception->getHeaders()['X-RM-Player-Error'] ?? null) === 'archive-unavailable') {
                $response->headers->set('X-RM-Player-Error','archive-unavailable');
                $response->headers->set('Cache-Control','private, no-store');
            }
        } elseif (!$request->expectsJson() && $exception instanceof AccessDeniedHttpException) {
            $response = response()->view('errors.403', [], 403);
        } else {
            $response = parent::render($request, $exception);
        }

        if (!\App\Support\SiteEnvironment::isPublic($request) || $response->getStatusCode() >= 400) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($request->is('player/*','preservation','preservation/*','playtime','playtime/*','library','library/*','lists','lists/*','api/v3/lists','api/v3/lists/*','api/v3/users/me/lists','api/v3/users/me/lists/*','api/v3/users/*/lists')) {
            $response->headers->set('Cache-Control','private, no-store');
            $response->headers->set('X-Robots-Tag','noindex, nofollow');
            $response->headers->set('Referrer-Policy','no-referrer');
        }

        if (\App\Support\MediaResponseHeaders::matches($request)) {
            \App\Support\MediaResponseHeaders::apply($response);
        }

        if ($request->is('reports','reports/*','reported/comments','reported/comments/*','api/v3/reports','api/v3/reports/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->remove('ETag');
            $response->headers->remove('Last-Modified');
        }

        if (\App\Support\SearchResponsePrivacy::matches($request)) {
            \App\Support\SearchResponsePrivacy::apply($response);
        }

        if ($request->is('tags','tags/*','ac_tag/*','api/v3/meta/tags')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->remove('ETag');
            $response->headers->remove('Last-Modified');
        }

        return $response;
    }

    /**
     * Convert an authentication exception into an unauthenticated response.
     *
     * @param \Illuminate\Http\Request                 $request
     * @param \Illuminate\Auth\AuthenticationException $exception
     *
     * @return \Illuminate\Http\Response
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($request->expectsJson()) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        return redirect()->guest('login');
    }
}
