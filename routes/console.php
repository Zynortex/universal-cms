<?php

use App\Cms\Content\ScheduledPublisher;
use App\Cms\Content\SearchIndex;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Публикация по времени. Без cron это делают посещения сайта: middleware PublishScheduled.
Schedule::call(fn () => app(ScheduledPublisher::class)->run())->name('content:publish')->everyMinute();

// Индекс поиска на большом сайте. Без cron его собирают сами поисковые запросы.
Schedule::call(fn () => app(SearchIndex::class)->fill(45))->name('content:search-index')->everyMinute();
