<?php

declare(strict_types=1);

namespace App\Support;

use Laravel\Scout\ModelObserver;
use Laravel\Scout\Searchable;
use Laravel\Scout\SearchableScope;

/**
 * SQL is authoritative. Keep explicit Scout operations available to operators,
 * but do not attach the legacy automatic write observer unless opted in.
 */
trait LegacyCatalogSearchable
{
    use Searchable;

    public static function bootSearchable(): void
    {
        static::addGlobalScope(new SearchableScope);
        static::whenBooted(function () {
            if (config('scout.legacy_catalog_sync', false) === true) {
                static::observe(new ModelObserver);
            }
            (new static)->registerSearchableMacros();
        });
    }
}
