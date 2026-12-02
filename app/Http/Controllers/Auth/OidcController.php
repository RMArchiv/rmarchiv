<?php

namespace App\Http\Controllers\Auth;

use App\Events\Obyx;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RegistrationDefaults;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class OidcController extends Controller
{
    public function redirect(Request $request)
    {
        abort_unless($request->isMethod('GET'), 405, '', ['Allow' => 'GET']);
        if (! config('oidc.enabled')) {
            abort(404);
        }

        // Failed discovery must not leave a previously issued login flow active.
        $request->session()->forget(['oidc_state', 'oidc_nonce']);
        try {
            $metadata = $this->metadata();
        } catch (\Throwable $exception) {
            \Log::warning('OIDC discovery failed.', ['exception_type' => get_class($exception)]);
            return $this->loginError(__('app.oidc_login_failed'));
        }

        $state = Str::random(40);
        $nonce = Str::random(40);

        $request->session()->put('oidc_state', $state);
        $request->session()->put('oidc_nonce', $nonce);

        $endpoint = $metadata['authorization_endpoint'];
        return redirect()->away($endpoint.(str_contains($endpoint, '?') ? '&' : '?').http_build_query([
            'client_id' => config('oidc.client_id'),
            'redirect_uri' => config('oidc.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('oidc.scopes'),
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request)
    {
        abort_unless($request->isMethod('GET'), 405, '', ['Allow' => 'GET']);
        if (! config('oidc.enabled')) {
            abort(404);
        }

        if ($request->filled('error')) {
            $request->session()->forget(['oidc_state', 'oidc_nonce']);
            return $this->loginError(__('app.oidc_login_failed'));
        }

        $state = $request->session()->pull('oidc_state');
        $callbackState = $request->input('state');
        $nonce = $request->session()->pull('oidc_nonce');
        if (!is_string($state) || $state === '' || !is_string($callbackState) || !hash_equals($state, $callbackState)) {
            return $this->loginError(__('app.oidc_login_failed'));
        }

        if (!is_string($nonce) || $nonce === '' || !is_string($request->input('code')) || !$request->filled('code')) {
            return $this->loginError(__('app.oidc_login_failed'));
        }

        try {
            $metadata = $this->metadata();
            $token = $this->exchangeCode($metadata['token_endpoint'], $request->get('code'));
            $idTokenClaims = $this->validateIdToken($token['id_token'] ?? '', $metadata);
            if (!is_string($idTokenClaims['nonce'] ?? null) || !hash_equals($nonce, $idTokenClaims['nonce'])) {
                throw new \RuntimeException('OIDC nonce mismatch.');
            }
            $userinfo = $this->userinfo($metadata['userinfo_endpoint'], $token['access_token'] ?? '');
            if (!is_string($idTokenClaims['sub'] ?? null) || $idTokenClaims['sub'] === ''
                || ($userinfo['sub'] ?? null) !== $idTokenClaims['sub']) {
                throw new \RuntimeException('OIDC subject mismatch.');
            }
            // UserInfo may supply profile attributes, not the signed identity.
            $claims = array_merge($idTokenClaims, $userinfo, ['iss' => $idTokenClaims['iss'], 'sub' => $idTokenClaims['sub']]);
            // Verification must describe the very same email address, not a
            // different address merged from another source.
            if (array_key_exists('email', $userinfo)) {
                $claims['email_verified'] = ($userinfo['email_verified'] ?? false) === true
                    || (($idTokenClaims['email_verified'] ?? false) === true
                        && ($idTokenClaims['email'] ?? null) === $userinfo['email']);
            } else {
                $claims['email_verified'] = ($idTokenClaims['email_verified'] ?? false) === true;
            }

            $user = $this->findOrCreateUser($claims);
        } catch (\Throwable $exception) {
            // HTTP/provider exceptions may contain credentials or private claims.
            \Log::warning('OIDC authentication failed.', ['exception_type' => get_class($exception)]);
            return $this->loginError(__('app.oidc_login_failed'));
        }

        if ($user->isBanned()) {
            return $this->loginError(__('app.account_suspended'));
        }
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    protected function exchangeCode(string $tokenEndpoint, string $code): array
    {
        $form = [
            'grant_type' => 'authorization_code',
            'client_id' => config('oidc.client_id'),
            'client_secret' => config('oidc.client_secret'),
            'redirect_uri' => config('oidc.redirect_uri'),
            'code' => $code,
        ];

        return $this->providerJson(Http::asForm()
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout(10)
            ->post($tokenEndpoint, $form));
    }

    protected function userinfo(string $userinfoEndpoint, string $accessToken): array
    {
        if ($accessToken === '') {
            throw new \RuntimeException('OIDC access_token fehlt.');
        }

        return $this->providerJson(Http::withToken($accessToken)
            ->acceptJson()
            ->withoutRedirecting()
            ->timeout(10)
            ->get($userinfoEndpoint));
    }

    protected function metadata(): array
    {
        $issuer = config('oidc.issuer');
        if (!$this->isHttpsEndpoint($issuer, false)
            || !is_string(config('oidc.client_id')) || config('oidc.client_id') === ''
            || !is_string(config('oidc.client_secret')) || config('oidc.client_secret') === '') {
            throw new \RuntimeException('OIDC ist nicht vollständig konfiguriert.');
        }

        $metadata = $this->providerJson(Http::acceptJson()
            ->withoutRedirecting()
            ->timeout(10)
            ->get(rtrim($issuer, '/').'/.well-known/openid-configuration'));

        // Reject inconsistent discovery before using any endpoint or sending credentials.
        if (($metadata['issuer'] ?? null) !== $issuer) {
            throw new \RuntimeException('OIDC discovery issuer mismatch.');
        }

        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $key) {
            if (!$this->isHttpsEndpoint($metadata[$key] ?? null)) {
                throw new \RuntimeException('OIDC discovery endpoint invalid.');
            }
        }

        return $metadata;
    }

    private function isHttpsEndpoint(mixed $url, bool $allowQuery = true): bool
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)
            || preg_match('/[\\x00-\\x20\\x7f\\\\\\\\]/', $url)) {
            return false;
        }
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['fragment']) && ($allowQuery || !isset($parts['query']));
    }

    private function providerJson(\Illuminate\Http\Client\Response $response): array
    {
        if (!$response->successful()) {
            throw new \RuntimeException('OIDC provider request failed.');
        }
        $data = $response->json();
        if (!is_array($data)) {
            throw new \RuntimeException('OIDC provider response invalid.');
        }

        return $data;
    }

    protected function validateIdToken(string $idToken, array $metadata): array
    {
        if ($idToken === '') {
            throw new \RuntimeException('OIDC id_token fehlt.');
        }

        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new \RuntimeException('OIDC id_token ist ungültig.');
        }

        $header = $this->jsonFromJwtPart($parts[0]);
        $claims = $this->jsonFromJwtPart($parts[1]);

        if (($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null)
            || $header['kid'] === '' || strlen($header['kid']) > 255) {
            throw new \RuntimeException('OIDC id_token nutzt keinen unterstützten Signaturalgorithmus.');
        }

        $key = $this->jwkForKid($metadata['jwks_uri'], $header['kid']);
        $publicKey = $this->publicKeyFromJwk($key);
        $signature = $this->base64UrlDecode($parts[2]);
        $signedData = $parts[0].'.'.$parts[1];

        if (openssl_verify($signedData, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            throw new \RuntimeException('OIDC id_token Signatur ist ungültig.');
        }

        if (($claims['iss'] ?? '') !== config('oidc.issuer') || ($metadata['issuer'] ?? '') !== config('oidc.issuer')) {
            throw new \RuntimeException('OIDC issuer stimmt nicht überein.');
        }

        $audience = $claims['aud'] ?? null;
        $audience = is_string($audience) ? [$audience] : $audience;
        if (!is_array($audience) || !array_is_list($audience)
            || count(array_filter($audience, fn ($item) => is_string($item) && $item !== '')) !== count($audience)
            || !in_array(config('oidc.client_id'), $audience, true)) {
            throw new \RuntimeException('OIDC audience stimmt nicht überein.');
        }

        if ((count($audience) > 1 || array_key_exists('azp', $claims))
            && ($claims['azp'] ?? null) !== config('oidc.client_id')) {
            throw new \RuntimeException('OIDC authorized party stimmt nicht überein.');
        }

        $now = time();
        if (!is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
            || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60
            || $claims['iat'] >= $claims['exp']
            || (array_key_exists('nbf', $claims) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 60))) {
            throw new \RuntimeException('OIDC token time claims invalid.');
        }

        return $claims;
    }

    protected function findOrCreateUser(array $claims): User
    {
        $issuer = $claims['iss'] ?? null;
        $subject = $claims['sub'] ?? null;
        $rawEmail = $claims['email'] ?? null;
        if (!is_string($issuer) || $issuer !== config('oidc.issuer') || strlen($issuer) > 255
            || !is_string($subject) || $subject === '' || strlen($subject) > 255
            || !is_string($rawEmail) || strlen($rawEmail) > 255 || !filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('OIDC identity claims are invalid.');
        }
        $email = Str::lower($rawEmail);

        return DB::transaction(function () use ($claims, $issuer, $subject, $email) {
            $user = User::where('oidc_provider', $issuer)
                ->where('oidc_subject', $subject)
                ->lockForUpdate()
                ->first();

            // A database collation may match different case/Unicode values.
            if ($user && ($user->oidc_provider !== $issuer || $user->oidc_subject !== $subject)) {
                throw new \RuntimeException('OIDC identity mismatch.');
            }
            $existingUserWithEmail = null;
            if (! $user) {
                $existingUserWithEmail = User::whereRaw('LOWER(email) = ?', [$email])
                    ->lockForUpdate()
                    ->first();
            }

            if (! $user && $existingUserWithEmail) {
                if (! config('oidc.link_existing_users_by_email')) {
                    throw new \RuntimeException('Ein lokaler Account mit dieser E-Mail existiert bereits, aber OIDC E-Mail-Mapping ist deaktiviert.');
                }

                $emailVerified = ($claims['email_verified'] ?? false) === true;
                if (! $emailVerified && config('oidc.require_verified_email_for_linking')) {
                    throw new \RuntimeException('Ein lokaler Account mit dieser E-Mail existiert bereits. Authentik muss email_verified=true mitsenden oder OIDC_REQUIRE_VERIFIED_EMAIL_FOR_LINKING muss deaktiviert werden.');
                }

                if ($existingUserWithEmail->oidc_provider !== null || $existingUserWithEmail->oidc_subject !== null) {
                    throw new \RuntimeException('OIDC account is already linked to a different identity.');
                }
                $user = $existingUserWithEmail;
            }

            if (! $user) {
                if (! config('oidc.auto_register')) {
                    throw new \RuntimeException('OIDC Auto-Registrierung ist deaktiviert.');
                }

                $defaults = app(RegistrationDefaults::class);
                $roleId = config('oidc.default_role_id');
                $role = $roleId ? $defaults->role((int) $roleId) : null;
                $user = User::create([
                    'name' => $this->nameFromClaims($claims, $email),
                    'email' => $email,
                    'password' => Hash::make(Str::random(64)),
                    'is_admin' => 0,
                    'oidc_provider' => $issuer,
                    'oidc_subject' => $subject,
                    'oidc_last_login_at' => now(),
                ]);

                $defaults->initialize($user, $role);
                event(new Obyx('register', $user->id));

                return $user;
            }

            if ($user->isBanned()) {
                throw new \RuntimeException(__('app.account_suspended'));
            }
            $user->forceFill([
                'oidc_provider' => $issuer,
                'oidc_subject' => $subject,
                'oidc_last_login_at' => now(),
            ])->save();

            app(RegistrationDefaults::class)->settings($user);

            return $user;
        });
    }

    protected function nameFromClaims(array $claims, string $email): string
    {
        $name = $claims['preferred_username']
            ?? $claims['nickname']
            ?? $claims['name']
            ?? Str::before($email, '@');

        return Str::limit(is_string($name) && trim($name) !== '' ? $name : Str::before($email, '@'), 255, '');
    }

    protected function loginError(string $message)
    {
        return redirect()->route('login')->withErrors(['oidc' => $message]);
    }

    protected function jwkForKid(string $jwksUri, string $kid): array
    {
        $jwks = $this->providerJson(Http::acceptJson()->withoutRedirecting()->timeout(10)->get($jwksUri));
        $keys = $jwks['keys'] ?? null;
        if (!is_array($keys)) {
            throw new \RuntimeException('OIDC JWKS invalid.');
        }

        $matches = array_values(array_filter($keys, fn ($key) => is_array($key) && ($key['kid'] ?? null) === $kid));
        if (count($matches) !== 1) {
            throw new \RuntimeException('OIDC JWKS key missing or ambiguous.');
        }

        $key = $matches[0];
        if (($key['use'] ?? 'sig') !== 'sig' || ($key['alg'] ?? 'RS256') !== 'RS256'
            || (array_key_exists('key_ops', $key) && (!is_array($key['key_ops']) || !in_array('verify', $key['key_ops'], true)))) {
            throw new \RuntimeException('OIDC JWKS key not intended for verification.');
        }

        return $key;
    }

    protected function publicKeyFromJwk(array $jwk): string
    {
        if (($jwk['kty'] ?? '') !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
            throw new \RuntimeException('OIDC JWK ist kein RSA Key.');
        }

        $modulus = $this->base64UrlDecode($jwk['n']);
        $exponent = $this->base64UrlDecode($jwk['e']);

        $components = $this->asn1Sequence(
            $this->asn1Integer($modulus).
            $this->asn1Integer($exponent)
        );

        return "-----BEGIN RSA PUBLIC KEY-----\n".
            chunk_split(base64_encode($components), 64, "\n").
            "-----END RSA PUBLIC KEY-----\n";
    }

    protected function jsonFromJwtPart(string $part): array
    {
        $json = json_decode($this->base64UrlDecode($part), true);

        if (! is_array($json)) {
            throw new \RuntimeException('OIDC JWT enthält ungültiges JSON.');
        }

        return $json;
    }

    protected function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4));
    }

    protected function asn1Integer(string $value): string
    {
        if (ord($value[0]) > 0x7f) {
            $value = "\x00".$value;
        }

        return "\x02".$this->asn1Length(strlen($value)).$value;
    }

    protected function asn1Sequence(string $value): string
    {
        return "\x30".$this->asn1Length(strlen($value)).$value;
    }

    protected function asn1Length(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xff).$bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
