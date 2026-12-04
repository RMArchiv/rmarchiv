<?php

declare(strict_types=1);

namespace App\Models\Builders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Hydrate collection text byte-for-byte across the legacy utf8mb3 connection.
 * Only model hydration is affected; counts, exists, writes and predicates are
 * unchanged. Explicit column projections retain their original shape.
 */
final class CollectionBuilder extends Builder
{
    private const TEXT = ['title', 'desc_md', 'desc_html'];
    private const COLUMNS = ['id','user_id','title','desc_md','desc_html','created_at','updated_at','is_public'];

    public function getModels($columns = ['*'])
    {
        $query = clone $this->getQuery();
        $selected = $query->columns ?? (array) $columns;
        $projection = [];
        foreach ($selected as $column) {
            if ($column === '*' || $column === 'user_lists.*') {
                foreach (self::COLUMNS as $field) {
                    $projection[] = $this->projection($field);
                }
            } elseif (is_string($column) && in_array($column, self::TEXT, true)) {
                $projection[] = $this->projection($column);
            } elseif (is_string($column) && str_starts_with($column,'user_lists.')
                && in_array(substr($column,11),self::TEXT,true)) {
                $projection[] = $this->projection(substr($column,11));
            } else {
                $projection[] = $column;
            }
        }
        // Keep existing select bindings, including withCount subqueries.
        $query->columns = $projection;
        return $this->getModel()->hydrate($query->get()->all())->all();
    }

    private function projection(string $field): string|Expression
    {
        return in_array($field,self::TEXT,true)
            ? new Expression('CAST(user_lists.'.$field.' AS BINARY) AS '.$field)
            : 'user_lists.'.$field;
    }
}
