<?php

namespace Modules\PriceList\Http\Controllers;

use Illuminate\View\View;
use Modules\PriceList\Models\PriceItem;

class PriceListController
{
    public function index(): View
    {
        return view('price-list::index', [
            // The limit keeps the page alive on a server with 128 MB. A longer list needs paginate().
            'items' => PriceItem::query()->visible()->orderBy('position')->orderBy('id')->limit(500)->get(),
        ]);
    }
}
