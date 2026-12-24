<?php

namespace App\Cms\Content;

use Illuminate\Database\Eloquent\Model;

/**
 * Модель, слова которой на большом сайте лежат в индексе поиска, см. SearchIndex.
 * Без этого трейта поиск по модели тоже работает, но перебирает тексты.
 */
trait Searchable
{
    /** @return array<int, string> столбцы, в которых ищет модуль: те же, что он передаёт в SearchQuery::find() */
    abstract public function searchColumns(): array;

    public static function bootSearchable(): void
    {
        static::saved(function (Model $model): void {
            ($model->wasRecentlyCreated || $model->wasChanged($model->searchColumns())) && app(SearchIndex::class)->update($model);
        });
        static::deleted(fn (Model $model) => app(SearchIndex::class)->forget($model));
    }
}
