<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use App\Support\SiteEnvironment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\Support\ArchiveFixtures;

final class DevProxySessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_explicit_proxy_addresses_and_necessary_headers_are_trusted(): void
    {
        config(['session.isolated' => true, 'trustedproxy.proxies' => ['192.0.2.10', '*', 'REMOTE_ADDR', '192.0.2.0/24']]);
        $middleware = new TrustProxies();

        try {
            foreach (['192.0.2.10', '192.0.2.11'] as $peer) {
                $request = Request::create('http://dev.rmarchiv.de/login', 'GET', [], [], [], [
                    'REMOTE_ADDR' => $peer,
                    'HTTP_X_FORWARDED_FOR' => '198.51.100.20',
                    'HTTP_X_FORWARDED_PROTO' => 'https',
                    'HTTP_X_FORWARDED_HOST' => 'other.invalid',
                    'HTTP_X_FORWARDED_PORT' => '8080',
                ]);
                $middleware->handle($request, function (Request $request) use ($peer) {
                    $trusted = $peer === '192.0.2.10';
                    $this->assertSame($trusted, $request->isSecure());
                    $this->assertSame($trusted ? '198.51.100.20' : $peer, $request->ip());
                    $this->assertSame('dev.rmarchiv.de', $request->getHost());
                    $this->assertSame($trusted ? 443 : 80, $request->getPort());
                    return response('ok');
                });
            }

            config(['trustedproxy.proxies' => '*']);
            $request = Request::create('http://dev.rmarchiv.de', 'GET', [], [], [], [
                'REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_PROTO' => 'https',
            ]);
            $middleware->handle($request, function (Request $request) {
                $this->assertFalse($request->isSecure());
                return response('ok');
            });
        } finally {
            Request::setTrustedProxies([], 0);
        }
    }

    public function test_development_cookie_and_guard_names_are_separate_and_login_logout_work(): void
    {
        $this->assertTrue(SiteEnvironment::isDevelopmentUrl('https://dev.rmarchiv.de'));
        $this->assertFalse(SiteEnvironment::isDevelopmentUrl('https://rmarchiv.de'));
        $this->assertFalse(SiteEnvironment::isDevelopmentUrl('https://dev.rmarchiv.de.other.invalid'));

        $legacy = Auth::guard('web');
        $legacyRemember = $legacy->getRecallerName();
        $legacyKey = $legacy->getName();

        config([
            'app.url' => 'https://dev.rmarchiv.de',
            'session.isolated' => true,
            'session.cookie' => '__Host-rmarchiv-dev-session',
            'session.domain' => null,
            'session.secure' => true,
            'session.same_site' => 'lax',
            'auth.guards.web.driver' => 'isolated-session',
            'cookie-consent.cookie_name' => '__Host-rmarchiv-dev-consent',
        ]);
        Auth::forgetGuards();
        $this->app->forgetInstance('session.store');
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('cookie');
        $guard = Auth::guard('web');
        $this->assertNotSame($legacyRemember, $guard->getRecallerName());
        $this->assertNotSame($legacyKey, $guard->getName());

        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests() { return false; }
        });

        $account = ArchiveFixtures::account('dev-login-fixture');
        $login = $this->get('https://dev.rmarchiv.de/login')->assertOk();
        $cookies = collect($login->headers->getCookies())->keyBy(fn ($cookie) => $cookie->getName());
        foreach (['__Host-rmarchiv-dev-session', '__Host-rmarchiv-dev-xsrf'] as $name) {
            $cookie = $cookies->get($name);
            $this->assertNotNull($cookie);
            $this->assertSame('', (string) $cookie->getDomain());
            $this->assertSame('/', $cookie->getPath());
            $this->assertTrue($cookie->isSecure());
            $this->assertSame('lax', $cookie->getSameSite());
        }
        $this->assertTrue($cookies->get('__Host-rmarchiv-dev-session')->isHttpOnly());
        $this->assertFalse($cookies->has('rmarchiv_cookie'));
        $this->assertFalse($cookies->has('XSRF-TOKEN'));

        $this->withSession(['_token' => 'fixture-csrf-token']);
        $credentials = ['email' => $account->email, 'password' => 'fixture-password-not-for-deployment', 'remember' => '1'];
        $this->postJson('https://dev.rmarchiv.de/login', $credentials)->assertStatus(419);
        foreach (['same-origin', 'same-site', 'cross-site'] as $origin) {
            $headers = ['Sec-Fetch-Site' => $origin];
            $this->postJson('https://dev.rmarchiv.de/login', $credentials, $headers)->assertStatus(419);
            $this->postJson('https://dev.rmarchiv.de/login', [...$credentials, '_token' => 'wrong'], $headers)->assertStatus(419);
            $this->assertGuest();
        }
        $response = $this->post('https://dev.rmarchiv.de/login', [...$credentials, '_token' => 'fixture-csrf-token'], ['Sec-Fetch-Site' => 'same-origin']);
        $response->assertRedirect();
        $this->assertAuthenticatedAs($account);
        $remember = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === $guard->getRecallerName());
        $this->assertNotNull($remember);
        $this->assertSame('', (string) $remember->getDomain());
        $this->assertTrue($remember->isSecure());
        $this->assertTrue($remember->isHttpOnly());
        $this->get('https://dev.rmarchiv.de/user_settings')->assertOk();
        $this->withSession(['_token' => 'fixture-logout-csrf']);
        $this->postJson('https://dev.rmarchiv.de/logout', [], ['Sec-Fetch-Site' => 'same-origin'])->assertStatus(419);
        $this->postJson('https://dev.rmarchiv.de/logout', ['_token' => 'wrong'], ['Sec-Fetch-Site' => 'same-origin'])->assertStatus(419);
        $this->assertAuthenticatedAs($account);
        $this->post('https://dev.rmarchiv.de/logout', ['_token' => 'fixture-logout-csrf'], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect();
        $this->assertGuest();
    }
}
