<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\QaDuplicateFixtureLifecycle;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Throwable;

final class QaDuplicateFixture extends Command
{
    protected $signature = 'qa:duplicate-fixture {--cleanup : Remove only the owned synthetic pair} {--force : Apply instead of preview}';
    protected $description = 'Create or clean one synthetic internal QA duplicate pair (dry-run by default)';

    public function handle(QaDuplicateFixtureLifecycle $fixture): int
    {
        if ($this->option('env') !== null || InternalQaCommandEnvironment::refusal() !== null) {
            $this->error('Internal QA environment refused.');
            return self::FAILURE;
        }
        // Do not trust APP_ENV alone. Tests must use the dedicated synthetic DB.
        $testing = app()->environment('testing')
            && config('database.default') === 'mysql'
            && config('database.connections.mysql.database') === 'rmarchiv_test'
            && config('database.connections.mysql.username') === 'rmarchiv_test'
            && in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'rmarchiv-test-db'], true);
        $dev = !app()->environment('testing')
            && parse_url((string) config('app.url'), PHP_URL_HOST) === 'dev.rmarchiv.de';
        if (!$testing && !$dev) {
            $this->error('Only the DEV application or isolated test database is permitted.');
            return self::FAILURE;
        }
        try {
            $result = $fixture->run((bool) $this->option('cleanup'), (bool) $this->option('force'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\DomainException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } catch (Throwable $e) {
            // Do not emit connection configuration, paths, or private evidence.
            $this->error('QA fixture operation failed closed. Inspect its audit and reserved paths before retrying.');
            return self::FAILURE;
        }
    }
}
