<?php

namespace App\Cms;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Записи модуля для sitemap.xml. Модуль добавляет их фильтром "sitemap.sources":
 *
 *   $hooks->addFilter('sitemap.sources', fn (array $sources) => $sources + [
 *       'products' => new SitemapSource(fn () => Product::query()->published()),
 *   ]);
 *
 * CMS читает их частями, поэтому записей может быть сколько угодно. У модели должен быть метод url() и числовой ключ.
 * Запрос отдаёт только опубликованное: CMS не проверяет это сама.
 */
class SitemapSource
{
    /**
     * @param  Closure(): Builder<covariant Model>  $query
     * @param  array<int, string>  $columns  столбцы, без которых url() не соберёт адрес; ключ и updated_at CMS добавит сама
     */
    public function __construct(public Closure $query, public array $columns = ['slug']) {}
}
