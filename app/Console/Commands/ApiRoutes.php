<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Dingo\Api\Console\Command\Routes;
use Illuminate\Support\Arr;

/**
 * Dingo 4.8 inherits RouteListCommand. Laravel 13 declares its options
 * through a signature instead of getOptions(), which would otherwise
 * replace Dingo's command name and omit its API-specific options.
 */
final class ApiRoutes extends Routes
{
    protected $signature = 'api:routes
        {--json : Output the route list as JSON}
        {--method= : Filter the routes by method}
        {--action= : Filter the routes by action}
        {--name= : Filter the routes by name}
        {--domain= : Filter the routes by domain}
        {--middleware= : Filter the routes by middleware}
        {--path= : Only show routes matching the given path pattern}
        {--except-path= : Do not display routes matching the given path pattern}
        {--r|reverse : Reverse the ordering of the routes}
        {--sort= : Column to sort by}
        {--except-vendor : Do not display routes defined by vendor packages}
        {--only-vendor : Only display routes defined by vendor packages}
        {--versions=* : Filter the routes by version}
        {--S|scopes=* : Filter the routes by scopes}
        {--protected : Filter the protected routes}
        {--unprotected : Filter the unprotected routes}
        {--short : Get an abridged version of the routes}';

    protected function getRoutes()
    {
        $routes = [];
        foreach ($this->router->getRoutes() as $collection) {
            foreach ($collection->getRoutes() as $route) {
                $row = $this->filterRoute([
                    'host' => $route->domain(),
                    'domain' => $route->domain(),
                    'middleware' => json_encode($route->middleware()),
                    'method' => implode('|', $route->methods()),
                    'uri' => $route->uri(),
                    'name' => $route->getName(),
                    'action' => $route->getActionName(),
                    'protected' => $route->isProtected() ? 'Yes' : 'No',
                    'versions' => implode(', ', $route->versions()),
                    'scopes' => implode(', ', $route->scopes()),
                    'rate' => $this->routeRateLimit($route),
                ]);
                // Dingo's filter returns null for excluded routes. Remove
                // them before sorting, otherwise a filtered sort throws.
                if ($row !== null) {
                    $routes[] = $row;
                }
            }
        }

        if ($sort = $this->option('sort')) {
            $routes = Arr::sort($routes, fn (array $row) => $row[$sort] ?? null);
        }
        if ($this->option('reverse')) {
            $routes = array_reverse($routes);
        }
        if ($this->option('short')) {
            $routes = array_map(fn (array $row) => Arr::only($row, ['method', 'uri', 'name', 'versions']), $routes);
        }

        return array_values(array_unique($routes, SORT_REGULAR));
    }

    protected function displayRoutes(array $routes)
    {
        if ($this->option('short') && !$this->option('json')) {
            $this->table(['Method', 'URI', 'Name', 'Version(s)'], $routes);
            return;
        }

        parent::displayRoutes($routes);
    }
}
