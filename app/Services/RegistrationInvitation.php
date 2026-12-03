<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Operator-issued, email-bound alternative to the image CAPTCHA.
 * There is deliberately no public issuance endpoint or automatic mail sender.
 */
final class RegistrationInvitation
{
    private const PREFIX = 'registration-invitation:v1:';
    private const TTL_SECONDS = 86400;

    public function issue(string $email): string
    {
        $email = trim($email);
        if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email address.');
        }

        if (!(Cache::getStore() instanceof LockProvider) || !is_string(config('app.key')) || config('app.key') === '') {
            throw new RuntimeException('Invitation storage or application key unavailable.');
        }

        $code = bin2hex(random_bytes(32));
        $key = $this->key($code);
        if (!Cache::put($key, [
            'recipient' => $this->recipient($email),
            'expires_at' => time() + self::TTL_SECONDS,
        ], self::TTL_SECONDS)) {
            throw new RuntimeException('Invitation could not be stored.');
        }
        return $code;
    }

    /**
     * Check and consume under a shared cache lock. Wrong recipients never consume
     * an invitation. A failure after consumption is fail-closed; reissue manually.
     */
    public function consume(string $code, string $email): bool
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $code) || !(Cache::getStore() instanceof LockProvider)
            || !is_string(config('app.key')) || config('app.key') === '') {
            return false;
        }
        $key = $this->key($code);
        try {
            return Cache::lock($key.':lock', 10)->block(3, function () use ($key, $email): bool {
                $record = Cache::get($key);
                if (!is_array($record)
                    || !is_string($record['recipient'] ?? null)
                    || !is_int($record['expires_at'] ?? null)
                    || $record['expires_at'] <= time()
                    || !hash_equals($record['recipient'], $this->recipient($email))) {
                    return false;
                }

                return Cache::forget($key);
            });
        } catch (LockTimeoutException $exception) {
            return false;
        }
    }

    private function key(string $code): string
    {
        return self::PREFIX.hash('sha256', $code);
    }

    private function recipient(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
    }
}
