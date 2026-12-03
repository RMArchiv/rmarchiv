<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Support\ArchiveFixtures;

final class AuthFormDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_login_preserves_email_and_links_errors_without_echoing_password(): void
    {
        $email = 'invalid-fixture@example.invalid';
        $secret = 'fixture-password-never-render';
        $this->from('/login')->post('/login', ['email' => $email, 'password' => $secret])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->get('/login')->assertOk()
            ->assertSee('value="'.$email.'"', false)
            ->assertSee('id="email-error"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('role="alert"', false)->assertDontSee($secret);
        $this->assertGuest();
    }

    public function test_registration_errors_preserve_only_safe_fields_and_keep_challenges(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'fixture-register-ui', 'email' => 'invalid-address',
            'password' => 'fixture-password-never-render', 'password_confirmation' => 'wrong',
            'captcha' => 'fixture-challenge-never-render', 'my_name' => 'bot',
        ])->assertRedirect('/register')->assertSessionHasErrors(['email', 'password']);
        $this->get('/register')->assertOk()
            ->assertSee('value="fixture-register-ui"', false)
            ->assertSee('value="invalid-address"', false)
            ->assertSee('id="password-error"', false)
            ->assertSee('aria-describedby="password-help password-error"', false)
            ->assertSee('name="my_name"', false)->assertSee('name="my_time"', false)
            ->assertSee('name="captcha"', false)
            ->assertDontSee('fixture-password-never-render')->assertDontSee('fixture-challenge-never-render');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_alternative_has_native_fields_and_preserves_existing_image_flow(): void
    {
        $this->get('/register')->assertOk()->assertSee('name="captcha"',false)
            ->assertSee(route('register',['method'=>'assisted']),false)
            ->assertDontSee('name="registration_code"',false);
        $this->get('/register?method=assisted')->assertOk()
            ->assertSee('name="registration_method" value="assisted"',false)
            ->assertSee('for="registration_code"',false)->assertSee('name="registration_code"',false)
            ->assertSee('name="my_name"',false)->assertSee('name="my_time"',false)
            ->assertSee('mailto:webmaster@rmarchiv.de',false)->assertDontSee('name="captcha"',false)
            ->assertSee(route('register',['method'=>'captcha']),false);
    }

    public function test_password_reset_view_and_real_isolated_reset_flow(): void
    {
        $user = ArchiveFixtures::account('fixture-reset-ui');
        $this->get('/password/reset')->assertOk()->assertSee('name="email"', false);
        $token = Password::broker()->createToken($user);
        $url = '/password/reset/'.$token.'?email='.urlencode($user->email);
        $this->get($url)->assertOk()
            ->assertSee('name="token" value="'.$token.'"', false)
            ->assertSee('value="'.$user->email.'"', false)
            ->assertSee('autocomplete="new-password"', false);
        $this->from($url)->post('/password/reset', [
            'token' => $token, 'email' => $user->email,
            'password' => 'fixture-new-password', 'password_confirmation' => 'fixture-new-password',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('fixture-new-password', $user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
        Notification::assertNothingSent();
    }
}
