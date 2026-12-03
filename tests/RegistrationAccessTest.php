<?php

declare(strict_types=1);

namespace Tests;

use App\Events\Obyx;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\ArchiveFixtures;

final class RegistrationAccessTest extends TestCase
{
    use RefreshDatabase;

    private function registration(string $name = 'fixture-signup'): array
    {
        $hash = Hash::make('fixturecaptcha');
        Cache::put('captcha_'.md5($hash), true, 60);
        $this->withSession(['captcha' => ['key' => $hash, 'sensitive' => false, 'encrypt' => false]]);

        return [
            'name' => $name, 'email' => $name.'@example.invalid',
            'password' => 'fixture-password', 'password_confirmation' => 'fixture-password',
            'my_name' => '', 'my_time' => Crypt::encrypt(time() - 10),
            'captcha' => 'fixturecaptcha',
        ];
    }

    private function role(string $name, int $id): void
    {
        DB::table('user_roles')->insert(['id' => $id, 'name' => $name]);
    }

    private function grant(int $role, string $permission): void
    {
        $id = DB::table('user_permissions')->insertGetId(['name' => $permission]);
        DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $id]);
    }

    public function test_local_signup_is_atomic_and_ignores_client_role_fields(): void
    {
        Event::fake([Obyx::class]);
        $this->role('admin', 4);
        $this->role('user', 19);
        $this->grant(4, 'admin-user');
        $this->grant(19, 'create-posts');
        $data = $this->registration();
        $this->post('/register', [...$data, 'is_admin' => 1, 'role_id' => 4, 'oidc_subject' => 'client-claim'])
            ->assertRedirect('/');
        $user = User::where('email', $data['email'])->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['user'], $user->roles()->pluck('name')->all());
        $this->assertTrue($user->hasPermission('create-posts'));
        $this->assertFalse($user->hasPermission('admin-user'));
        $this->assertSame(0, (int) $user->is_admin);
        $this->assertNull($user->oidc_subject);
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'is_admin' => 0, 'is_moderator' => 0, 'is_banned' => 0]);
        $this->getJson('/users/perm/user')->assertForbidden();
        Event::assertDispatched(Obyx::class);
    }

    public function test_missing_or_privileged_default_role_fails_without_partial_account(): void
    {
        Event::fake([Obyx::class]);
        $this->role('admin', 4);
        $this->postJson('/register', $this->registration())->assertStatus(503);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_settings', 0);
        $this->role('user', 19);
        $this->grant(19, 'admin-user');
        $this->postJson('/register', $this->registration())->assertStatus(503);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_role_user', 0);
        $this->assertGuest();
        Event::assertNotDispatched(Obyx::class);
    }

    public function test_registration_validates_payload_and_keeps_captcha_and_honeypot(): void
    {
        $this->role('user', 4);
        foreach ([
            ['name' => ['bad']], ['email' => ['bad']], ['password' => ['bad']],
            ['password' => 'short', 'password_confirmation' => 'short'],
            ['password' => str_repeat('ä', 37), 'password_confirmation' => str_repeat('ä', 37)],
            ['captcha' => 'wrong'], ['my_name' => 'bot'], ['my_time' => Crypt::encrypt(time())],
            ['my_time' => ['bad']],
        ] as $invalid) {
            $this->postJson('/register', array_replace($this->registration(), $invalid))->assertUnprocessable();
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    private function assistedRegistration(string $code, string $name = 'fixture-assisted'): array
    {
        $data = $this->registration($name);
        unset($data['captcha']);
        return [...$data, 'registration_method'=>'assisted', 'registration_code'=>$code];
    }

    public function test_assisted_registration_is_email_bound_single_use_and_never_grants_extra_roles(): void
    {
        Event::fake([Obyx::class]);
        $this->role('user', 19);
        $this->role('admin', 4);
        $this->grant(4, 'admin-user');
        $invitations = app(\App\Services\RegistrationInvitation::class);
        $code = $invitations->issue('fixture-assisted@example.invalid');
        $data = $this->assistedRegistration($code);
        $this->postJson('/register', [...$data, 'email'=>'other@example.invalid'])->assertUnprocessable()
            ->assertJsonValidationErrors('registration_code');
        $this->postJson('/register', [...$data, 'my_name'=>'bot'])->assertUnprocessable()
            ->assertJsonValidationErrors('my_name');
        $this->postJson('/register', [...$data, 'my_time'=>Crypt::encrypt(time())])->assertUnprocessable()
            ->assertJsonValidationErrors('my_time');
        $this->postJson('/register', [...$data, 'captcha'=>'fixturecaptcha'])->assertUnprocessable()
            ->assertJsonValidationErrors('captcha');
        $this->postJson('/register', [...$data, 'registration_method'=>['assisted']])->assertUnprocessable()
            ->assertJsonValidationErrors('registration_method');
        $this->assertDatabaseCount('users', 0);
        $this->post('/register', [...$data, 'is_admin'=>1, 'role_id'=>4])->assertRedirect('/');
        $account = User::where('email', $data['email'])->firstOrFail();
        $this->assertAuthenticatedAs($account);
        $this->assertSame(['user'], $account->roles()->pluck('name')->all());
        $this->assertSame(0, (int) $account->is_admin);
        $this->assertFalse($account->hasPermission('admin-user'));
        $this->assertFalse($invitations->consume($code, $data['email']));
        Event::assertDispatched(Obyx::class);
    }

    public function test_assisted_registration_rejects_missing_invalid_and_expired_codes_without_flashing_them(): void
    {
        $this->role('user', 19);
        $service = app(\App\Services\RegistrationInvitation::class);
        $code = $service->issue('fixture-assisted@example.invalid');
        $data = $this->assistedRegistration($code);
        $this->postJson('/register', [...$data, 'registration_code'=>''])->assertUnprocessable()
            ->assertJsonValidationErrors('registration_code');
        $this->postJson('/register', [...$data, 'registration_code'=>['bad']])->assertUnprocessable()
            ->assertJsonValidationErrors('registration_code');
        $this->postJson('/register', [...$data, 'registration_method'=>'captcha'])->assertUnprocessable()
            ->assertJsonValidationErrors(['captcha','registration_code']);
        $this->travel(25)->hours();
        $data['my_time'] = Crypt::encrypt(time() - 10);
        $this->from('/register?method=assisted')->post('/register', $data)
            ->assertRedirect('/register?method=assisted')->assertSessionHasErrors('registration_code')
            ->assertSessionMissing('_old_input.registration_code');
        $this->get('/register?method=assisted')->assertOk()->assertSee('id="registration_code-error"',false)
            ->assertDontSee($code,false);
        $this->travelBack();
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_assisted_registration_and_image_registration_share_post_rate_limit(): void
    {
        $this->role('user', 19);
        for ($i=0; $i<10; $i++) {
            $this->postJson('/register', [])->assertUnprocessable();
        }
        $this->postJson('/register', ['registration_method'=>'assisted'])->assertStatus(429);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_legacy_api_uses_existing_hashed_token_and_rejects_banned_accounts(): void
    {
        $member = ArchiveFixtures::account('legacy-member');
        $banned = ArchiveFixtures::account('legacy-banned', 'member', true);
        $this->getJson('/api/v2/test')->assertUnauthorized();
        $this->getJson('/api/v2/test', ['Authorization' => 'Bearer invalid'])->assertUnauthorized();
        foreach ([$member, $banned] as $user) {
            DB::table('users')->where('id', $user->id)->update(['api_token' => hash('sha256', 'fixture-token-'.$user->id)]);
        }
        $this->getJson('/api/v2/test', ['Authorization' => 'Bearer fixture-token-'.$member->id])->assertOk()->assertContent('1');
        $this->getJson('/api/v2/test', ['Authorization' => 'Bearer fixture-token-'.$banned->id])->assertForbidden();
        $this->postJson('/api/v2/auth/login', [])->assertStatus(501);
        $response = $this->postJson('/api/v3/auth/login', ['email' => $member->email, 'password' => 'fixture-password-not-for-deployment'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v2/test', ['Authorization' => 'Bearer '.$response->json('data.token')])->assertOk();
    }

    public function test_existing_local_password_remains_valid_and_audit_is_read_only(): void
    {
        $user = ArchiveFixtures::account('fixture-local-login', 'user');
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make('old123')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'old123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $game = ArchiveFixtures::game($user);
        $this->artisan('security:audit-access-defaults')
            ->expectsOutputToContain('"name":"user"')
            ->expectsOutput('{"active_archives":1,"outside_games_prefix":1}')
            ->assertSuccessful();
        $this->assertDatabaseHas('games_files', ['id' => $game['file'], 'filename' => 'fixtures/synthetic-'.$game['game'].'.zip']);
        $this->assertDatabaseCount('users', 1);
    }

    private function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private function provider(array $claims = [], array $userinfo = [], bool $validSignature = true, array $metadata = [], array $keyAttributes = [], int $tokenStatus = 200): void
    {
        $issuer = 'https://provider.example.invalid/';
        config([
            'oidc.enabled' => true, 'oidc.issuer' => $issuer, 'oidc.client_id' => 'fixture-client',
            'oidc.client_secret' => 'fixture-secret', 'oidc.auto_register' => true,
            'oidc.link_existing_users_by_email' => true, 'oidc.require_verified_email_for_linking' => true,
        ]);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $payload = array_replace([
            'iss' => $issuer, 'sub' => 'fixture-subject', 'aud' => 'fixture-client',
            'iat' => time() - 10, 'exp' => time() + 300, 'nonce' => 'fixture-nonce', 'email' => 'oidc-fixture@example.invalid',
            'email_verified' => true, 'preferred_username' => 'oidc-fixture',
        ], $claims);
        $jwt = $this->base64url(json_encode(['alg' => 'RS256', 'kid' => 'fixture'], JSON_THROW_ON_ERROR)).'.'
            .$this->base64url(json_encode($payload, JSON_THROW_ON_ERROR));
        openssl_sign($jwt, $signature, $key, OPENSSL_ALGO_SHA256);
        $jwt .= '.'.$this->base64url($validSignature ? $signature : 'invalid');
        // Each simulated provider response must replace the previous stub set.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([
            $issuer.'.well-known/openid-configuration' => Http::response(array_replace([
                'issuer' => $issuer, 'authorization_endpoint' => $issuer.'authorize',
                'token_endpoint' => $issuer.'token', 'userinfo_endpoint' => $issuer.'userinfo', 'jwks_uri' => $issuer.'keys',
            ], $metadata)),
            $issuer.'token' => Http::response(['id_token' => $jwt, 'access_token' => 'fixture-access'], $tokenStatus),
            $issuer.'keys' => Http::response(['keys' => [array_replace(['kid' => 'fixture', 'kty' => 'RSA',
                'n' => $this->base64url($rsa['n']), 'e' => $this->base64url($rsa['e'])], $keyAttributes)]]),
            $issuer.'userinfo' => Http::response(array_replace(['sub' => $payload['sub'], 'email' => $payload['email'], 'email_verified' => $payload['email_verified']], $userinfo)),
        ]);
    }

    private function oidcCallback()
    {
        return $this->withSession(['oidc_state' => 'fixture-state', 'oidc_nonce' => 'fixture-nonce'])
            ->get('/auth/oidc/callback?state=fixture-state&code=fixture-code');
    }

    public function test_oidc_signup_is_bound_to_signed_identity_and_safe_default_role(): void
    {
        Event::fake([Obyx::class]);
        $this->role('user', 4);
        $this->provider([], ['iss' => 'https://wrong.example.invalid']);
        $this->oidcCallback()->assertRedirect('/');
        $user = User::where('email', 'oidc-fixture@example.invalid')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('https://provider.example.invalid/', $user->oidc_provider);
        $this->assertSame('fixture-subject', $user->oidc_subject);
        $this->assertSame(['user'], $user->roles()->pluck('name')->all());
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id]);
    }

    public function test_oidc_cannot_relink_an_existing_identity_or_grant_roles_again(): void
    {
        Event::fake([Obyx::class]);
        $user = ArchiveFixtures::account('oidc-fixture', 'moderator');
        $this->role('user', 4);
        $user->forceFill(['oidc_provider' => 'https://provider.example.invalid/', 'oidc_subject' => 'original-subject'])->save();
        $this->provider();
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('original-subject', $user->fresh()->oidc_subject);
        $this->provider(['sub' => 'original-subject']);
        $this->oidcCallback()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['moderator'], $user->fresh()->roles()->pluck('name')->all());
    }

    public function test_oidc_verified_email_link_preserves_existing_roles_and_rejects_mixed_claims(): void
    {
        Event::fake([Obyx::class]);
        $user = ArchiveFixtures::account('oidc-fixture', 'moderator');
        $this->role('user', 4);
        $this->provider(['email' => 'different@example.invalid'], ['email' => $user->email, 'email_verified' => false]);
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($user->fresh()->oidc_subject);
        $this->provider(['email' => $user->email, 'email_verified' => false]);
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->provider(['email' => $user->email]);
        $this->oidcCallback()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('fixture-subject', $user->fresh()->oidc_subject);
        $this->assertSame(['moderator'], $user->fresh()->roles()->pluck('name')->all());
    }

    public function test_oidc_rejects_missing_state_subject_mismatch_wrong_signature_and_unsafe_role(): void
    {
        Event::fake([Obyx::class]);
        $this->role('admin', 4);
        $this->provider();
        $this->get('/auth/oidc/callback?code=fixture-code')->assertRedirect(route('login'));
        Http::assertNothingSent();
        $this->provider([], ['sub' => 'wrong-subject']);
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->provider([], [], false);
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->provider(['iss' => 'https://wrong.example.invalid']);
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->provider(['nonce' => 'wrong-nonce']);
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->provider();
        $this->oidcCallback()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_settings', 0);
    }

    public function test_oidc_discovery_rejects_bad_issuer_and_endpoints_before_using_them(): void
    {
        foreach ([
            ['issuer' => 'https://other.example.invalid/'],
            ['authorization_endpoint' => 'http://provider.example.invalid/authorize'],
            ['token_endpoint' => 'http://provider.example.invalid/token'],
            ['userinfo_endpoint' => 'https://user@provider.example.invalid/userinfo'],
            ['jwks_uri' => 'https://provider.example.invalid/keys#fragment'],
            ['jwks_uri' => ['https://provider.example.invalid/keys']],
        ] as $metadata) {
            $this->provider(metadata: $metadata);
            $this->withSession(['oidc_state' => 'old-state', 'oidc_nonce' => 'old-nonce'])
                ->get('/auth/oidc')->assertRedirect(route('login'))
                ->assertSessionMissing('oidc_state')->assertSessionMissing('oidc_nonce');
            Http::assertSentCount(1);

            $this->provider(metadata: $metadata);
            $this->oidcCallback()->assertRedirect(route('login'));
            Http::assertSentCount(1);
            $this->assertGuest();
        }
        $this->provider(metadata: ['authorization_endpoint' => 'https://provider.example.invalid/authorize?existing=1']);
        $response = $this->get('/auth/oidc')->assertRedirect();
        $location = $response->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('1', $params['existing']);
        $this->assertSame('fixture-client', $params['client_id']);
        $this->assertSame(session('oidc_state'), $params['state']);
        $this->assertSame(session('oidc_nonce'), $params['nonce']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_oidc_rejects_invalid_token_time_audience_and_key_contracts(): void
    {
        Event::fake([Obyx::class]);
        $this->role('user', 4);
        foreach ([
            ['exp' => time() - 1], ['exp' => (string) (time() + 300)],
            ['iat' => null], ['iat' => time() + 120], ['nbf' => time() + 120],
            ['aud' => ['fixture-client', 'other']], ['aud' => ['fixture-client', 1]],
            ['aud' => ['fixture-client', 'other'], 'azp' => 'other'],
            ['azp' => ''], ['nonce' => 'wrong-nonce'],
        ] as $claims) {
            $this->provider($claims);
            $this->oidcCallback()->assertRedirect(route('login'));
            Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/userinfo'));
            $this->assertGuest();
        }
        foreach ([['use' => 'enc'], ['alg' => 'RS512'], ['key_ops' => ['encrypt']]] as $attributes) {
            $this->provider(keyAttributes: $attributes);
            $this->oidcCallback()->assertRedirect(route('login'));
            Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/userinfo'));
            $this->assertGuest();
        }
        $this->provider(tokenStatus: 302);
        $this->oidcCallback()->assertRedirect(route('login'));
        Http::assertSentCount(2);
        $this->assertDatabaseCount('users', 0);

        $this->provider(['aud' => ['fixture-client', 'other'], 'azp' => 'fixture-client', 'nbf' => time() - 10]);
        $this->oidcCallback()->assertRedirect('/');
        $this->assertAuthenticated();
        $this->assertDatabaseCount('users', 1);
    }
}
