<?php

namespace App\Support\Platform;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class PlatformList
{
    public static function paginate(Builder $query, array $filters): LengthAwarePaginator
    {
        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';

        return $query->orderBy($sort, $direction)->when($sort !== 'id', fn (Builder $query) => $query->orderBy('id', $direction))
            ->paginate($filters['per_page'] ?? 15)->appends($filters);
    }

    public static function search(Builder $query, string $value, array $columns): void
    {
        $pattern = '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->where(function (Builder $matches) use ($pattern, $columns): void {
            foreach ($columns as $column) {
                $matches->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    public static function filters(Builder $query, array $filters, array $columns): Builder
    {
        foreach (array_intersect_key($filters, array_flip($columns)) as $name => $value) {
            $query->where($name, $value);
        }

        return $query;
    }

    public static function dates(Builder $query, array $filters, string $column): void
    {
        if (isset($filters['from'])) {
            $query->where($column, '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where($column, '<=', $filters['to'].' 23:59:59');
        }
    }
}
