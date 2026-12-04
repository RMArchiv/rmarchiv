<?php

declare(strict_types=1);

namespace App\Support;

final class InternalQaCommandEnvironment
{
    /** Return a refusal message unless every effective APP_ENV signal is explicitly non-production and supported. */
    public static function refusal(): ?string
    {
        $signals = [
            config('app.env'),
            getenv('APP_ENV') ?: null,
            $_ENV['APP_ENV'] ?? null,
            $_SERVER['APP_ENV'] ?? null,
        ];
        $values = array_values(array_unique(array_filter(array_map(
            static fn ($value): string => strtolower(trim((string) $value)),
            $signals
        ), static fn (string $value): bool => $value !== '')));

        if (in_array('production', $values, true)) {
            return 'Internal QA classification commands are disabled in production.';
        }

        $allowed = ['testing', 'local', 'development', 'dev'];
        if ($values === [] || count(array_diff($values, $allowed)) > 0) {
            return 'Unknown or unsupported environment; refusing internal QA classification.';
        }

        return null;
    }
}
