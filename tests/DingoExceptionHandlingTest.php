<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class DingoExceptionHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_handler_preserves_safe_error_statuses(): void
    {
        config(['app.debug' => false, 'api.debug' => false]);
        $handler = app(\Dingo\Api\Contract\Debug\ExceptionHandler::class);
        $handler->setDebug(false);
        \Illuminate\Support\Facades\Log::spy();

        // These routes exist only in this test application, never in the deployed router.
        Route::get('/api/qa-error-test/auth', fn () => throw new AuthenticationException('QA_INTERNAL_SECRET'));
        Route::get('/api/qa-error-test/missing', fn () => abort(404));
        Route::post('/api/qa-error-test/validation', function (Request $request) {
            $request->validate(['required_field' => 'required']);
        });
        Route::get('/api/qa-error-test/runtime', fn () => throw new \RuntimeException('QA_INTERNAL_SECRET'));
        Route::get('/api/qa-error-test/forbidden', fn () => throw new AuthorizationException('QA_INTERNAL_SECRET'));
        Route::get('/api/qa-error-test/hidden', fn () => throw (new AuthorizationException('QA_INTERNAL_SECRET'))->withStatus(404));
        Route::post('/api/qa-error-test/csrf', fn () => throw new \Illuminate\Session\TokenMismatchException('QA_INTERNAL_SECRET'));

        // Exercise the same exception binding installed by Dingo for matched API requests.
        app()->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, $handler);

        foreach ([
            ['GET', 'auth', 401],
            ['GET', 'missing', 404],
            ['POST', 'validation', 422],
            ['POST', 'csrf', 419],
            ['GET', 'runtime', 500],
            ['GET', 'forbidden', 403],
            ['GET', 'hidden', 404],
        ] as [$method, $path, $status]) {
            $response = $this->json($method, '/api/qa-error-test/'.$path)->assertStatus($status);
            if ($path === 'csrf') {
                $response->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer');
            }
            $body = $response->getContent();
            foreach (['trace', 'exception', '/var/www', 'RuntimeException', 'AuthorizationException', 'AuthenticationException', 'QA_INTERNAL_SECRET'] as $private) {
                $this->assertStringNotContainsStringIgnoringCase($private, $body);
            }
        }

        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')
            ->withArgs(fn ($message) => str_contains((string) $message, 'QA_INTERNAL_SECRET'))
            ->atLeast()->once();
    }
}
