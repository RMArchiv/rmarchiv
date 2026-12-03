<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RegistrationInvitation;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;

final class IssueRegistrationInvitation extends Command
{
    protected $signature = 'security:registration-invite';
    protected $description = 'Interactively issue a one-use, email-bound assisted registration code after operator review';

    public function handle(RegistrationInvitation $invitations): int
    {
        if (!in_array(config('cache.default'), ['file','redis','database','memcached'], true)
            || !(Cache::getStore() instanceof LockProvider)) {
            $this->error('A persistent cache shared with the web process and supporting locks is required.');
            return self::FAILURE;
        }
        $email = $this->ask('Email address of the reviewed requester');
        if (!is_string($email) || strlen(trim($email)) > 255 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');
            return self::FAILURE;
        }
        $email = trim($email);
        if (User::where('email', $email)->exists()) {
            $this->error('An account already exists. Use the existing account recovery flow.');
            return self::FAILURE;
        }
        if (!$this->confirm('Have you reviewed the request and confirmed that you will send the code only to this address?', false)) {
            return self::FAILURE;
        }

        $code = $invitations->issue($email);
        $this->info('One-use code, expires in 24 hours. Send privately; do not log or publish it.');
        $this->line($code);
        return self::SUCCESS;
    }
}
