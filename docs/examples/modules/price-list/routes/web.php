<?php

use Illuminate\Support\Facades\Route;
use Modules\PriceList\Http\Controllers\PriceListController;

// Name the route: route('price-list.index') adds the folder of the site and the prefix of the language by itself.
Route::get('price-list', [PriceListController::class, 'index'])->name('price-list.index');
