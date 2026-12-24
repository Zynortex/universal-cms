<?php

namespace App\Cms\Content;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Списки больших таблиц: сначала находим номера записей, потом читаем сами записи.
 *
 * Для номера, даты и статуса базе хватает индекса, а строка целиком несёт с собой и текст. На 60 000 записей далёкая
 * страница списка так открывается за десятки миллисекунд вместо десяти секунд, см. docs/performance.md.
 */
class Rows
{
    /** @return Collection<int, Model> */
    public static function get(Builder $query): Collection
    {
        if (! self::canSplit($query)) {
            return $query->get();
        }

        $model = $query->getModel();
        $ids = self::light($query)->pluck($model->getQualifiedKeyName())->all();

        if ($ids === []) {
            return $model->newCollection();
        }

        // Условия уже сработали. От запроса остаются связи, столбцы и то, что он делает с готовыми записями, например перевод.
        $rows = $model->newQueryWithoutScopes()->toBase()->whereIntegerInRaw($model->getQualifiedKeyName(), $ids);
        $rows->columns = $query->getQuery()->columns;
        $order = array_flip($ids);

        return (clone $query)->withoutGlobalScopes()->setQuery($rows)->get()
            ->sortBy(fn (Model $found) => $order[$found->getKey()])->values();
    }

    public static function count(Builder $query): int
    {
        return self::canSplit($query) ? self::light($query)->getCountForPagination() : $query->toBase()->getCountForPagination();
    }

    /** @return LengthAwarePaginator<int, Model> */
    public static function paginate(Builder $query, int $perPage, string $pageName = 'page', ?int $page = null): LengthAwarePaginator
    {
        $page ??= Paginator::resolveCurrentPage($pageName);
        $total = self::count($query);

        return new LengthAwarePaginator(
            $total > ($page - 1) * $perPage ? self::get((clone $query)->forPage($page, $perPage)) : $query->getModel()->newCollection(),
            $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => $pageName],
        );
    }

    /** Запрос без строк целиком. MySQL и MariaDB сами часто выбирают первичный ключ, а он хранит всю строку вместе с текстом. */
    public static function light(Builder $query): QueryBuilder
    {
        $base = (clone $query)->toBase();

        return in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? $base->ignoreIndex('primary') : $base;
    }

    /** Запрос чужого модуля может быть любым. Сложный выполняем как есть. */
    protected static function canSplit(Builder $query): bool
    {
        $base = $query->getQuery();

        return $query->getModel()->getKeyType() === 'int' && is_string($base->from) && ! str_contains($base->from, ' ')
            && ! $base->joins && ! $base->groups && ! $base->havings && ! $base->unions && ! $base->distinct && ! $base->lock && ! $base->indexHint
            && ! array_any($base->columns ?? [], fn (mixed $column) => $column instanceof Expression);
    }
}
