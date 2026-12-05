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
        if (!$request->expectsJson() && $exception instanceof NotFoundHttpException) {
            $response = response()->view('errors.404', [], 404);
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
