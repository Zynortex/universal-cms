<?php

namespace App\Filament\Concerns;

use App\Cms\Content\Rows;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;

/** Список админки, в котором могут быть десятки тысяч записей с большими текстами. */
trait ListsManyRecords
{
    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        $perPage = $this->getTableRecordsPerPage();

        return Rows::paginate($query, $perPage === 'all' ? max(1, Rows::count($query)) : (int) $perPage, $this->getTablePaginationPageName())->onEachSide(0);
    }
}
