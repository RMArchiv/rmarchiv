<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PrivacyBackupEnvelope;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class PrivacyBackupEnvelopeCommand extends Command
{
    protected $signature = 'privacy:backup-envelope
        {mode : seal, verify or restore}
        {artifact : Canonical private cold.tar or backup.sql path}
        {key-dir : Separate private key directory}
        {--expected-sha256= : Independently recorded plaintext SHA-256}
        {--expected-bytes= : Independently recorded plaintext size}
        {--expected-revision= : Exact checked out DEV revision}
        {--restore-dir= : Separate empty private output directory for restore mode}';

    protected $description = 'Authenticate and encrypt or recover offline DEV rehearsal backup artifacts';

    public function handle(PrivacyBackupEnvelope $envelope): int
    {
        try {
            $interfaces = function_exists('net_get_interfaces') ? net_get_interfaces() : false;
            $readOnlyCode = false;
            foreach (@file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                $fields = explode(' ', $line);
                if (($fields[4] ?? null) === base_path() && in_array('ro', explode(',', $fields[5] ?? ''), true)) {
                    $readOnlyCode = true;
                }
            }
            $revision = (string) $this->option('expected-revision');
            $bytes = $this->option('expected-bytes');
            $mode = $this->argument('mode');
            $restore = $this->option('restore-dir');
            if ($this->option('env') !== null || !app()->runningInConsole() || app()->environment('testing')
                || InternalQaCommandEnvironment::refusal() !== null
                || config('app.url') !== 'https://dev.rmarchiv.de' || config('app.debug') !== false
                || config('session.driver') !== 'array' || config('cache.default') !== 'array'
                || config('mail.default') !== 'array' || config('oidc.enabled')
                || !$readOnlyCode || !is_array($interfaces) || array_keys($interfaces) !== ['lo']
                || !preg_match('/\A[a-f0-9]{40}\z/', $revision)
                || trim((string) @file_get_contents(base_path('.git/HEAD'))) !== 'ref: refs/heads/dev'
                || trim((string) @file_get_contents(base_path('.git/refs/heads/dev'))) !== $revision
                || !is_string($bytes) || !ctype_digit($bytes) || (int) $bytes < 1 || (string) (int) $bytes !== $bytes
                || !in_array($mode, ['seal', 'verify', 'restore'], true)
                || ($mode === 'restore' ? !is_string($restore) || $restore === '' : $restore !== null)) {
                throw new RuntimeException('Verified offline backup context required.');
            }
            $artifact = (string) $this->argument('artifact');
            $keyDirectory = (string) $this->argument('key-dir');
            $digest = (string) $this->option('expected-sha256');
            $receipt = $mode === 'seal'
                ? $envelope->seal($artifact, $keyDirectory, $digest, (int) $bytes)
                : $envelope->verify($artifact, $keyDirectory, $digest, (int) $bytes, $restore);
            $this->line(json_encode(['mode' => $mode] + $receipt, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Backup envelope refused or failed. Preserve the artifacts and keep the restore quarantined.');
            return self::FAILURE;
        }
    }
}
