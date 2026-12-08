<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Foundation\Application;

/**
 * Console-only configuration for the explicit offline recovery environment.
 * Ordinary HTTP, scheduled tasks, config-cache generation and normal CLI
 * invocations retain the existing database-session and application settings.
 */
final class OfflinePrivacyRuntime
{
    private const COMMANDS = [
        'privacy:offline-inventory',
        'privacy:backup-envelope',
        'privacy:restore-inventory',
        'privacy:restore-checkpoint',
        'privacy:db-journal',
        'privacy:db-journal-fixture',
        'privacy:restore-fixture',
        'privacy:retention-assess',
    ];

    public static function configure(Application $app): bool
    {
        $config = $app['config'];
        if (PHP_SAPI !== 'cli' || getenv('RMARCHIV_PRIVACY_OFFLINE') !== '1'
            || !in_array($_SERVER['argv'][1] ?? null, self::COMMANDS, true)
            || getenv('APP_ENV') !== 'dev' || $config->get('app.env') !== 'dev'
            || $config->get('app.url') !== 'https://dev.rmarchiv.de'
            || $config->get('app.debug') !== false
            || $config->get('database.default') !== 'mysql'
            || $config->get('database.connections.mysql.host') !== '127.0.0.1'
            || $config->get('oidc.enabled') !== false
            || $config->get('player.mv_runtime_enabled') !== false
            || $config->get('playtime.community_public_enabled') !== false
            || $config->get('playtime.community_aggregation_enabled') !== false) {
            return false;
        }
        $interfaces = function_exists('net_get_interfaces') ? net_get_interfaces() : false;
        if (!is_array($interfaces) || array_keys($interfaces) !== ['lo']) return false;
        $readOnlyCode = false;
        foreach (@file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $fields = explode(' ', $line);
            if (($fields[4] ?? null) === $app->basePath() && in_array('ro', explode(',', $fields[5] ?? ''), true)) {
                $readOnlyCode = true;
            }
        }
        if (!$readOnlyCode) return false;

        $config->set([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'mail.default' => 'array',
            'mail.driver' => 'array',
            'mail.mailers.array' => ['transport' => 'array'],
            'scout.driver' => 'null',
            'nightwatch.enabled' => false,
            'debugbar.enabled' => false,
        ]);
        return true;
    }
}
