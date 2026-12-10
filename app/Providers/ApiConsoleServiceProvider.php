<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\ApiRoutes;
use Dingo\Api\Console\Command\Routes;
use Illuminate\Support\ServiceProvider;

final class ApiConsoleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Keep Dingo's registered command and real router; no vendor edits.
        $this->app->bind(Routes::class, ApiRoutes::class);
    }
}
