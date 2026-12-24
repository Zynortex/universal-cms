<?php

/*
 * The copy of the database that an update of the CMS makes and puts back, in steps of 4 seconds and with 128 MB, as on a
 * real site: php -d memory_limit=128M scripts/perf/copy.php. Run it only in a copy made by measure.sh.
 */

use App\Cms\Update\Runtime\DatabaseCopy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$sqlite = DB::connection()->getDriverName() === 'sqlite';
$file = $sqlite ? DB::connection()->getDatabaseName() : '';
$directory = storage_path('app/perf-copy');

foreach (['backup', 'restore'] as $action) {
    $cursor = [];
    $steps = [];

    do {
        $start = microtime(true);
        // Every step is a new request on a site, so the object is new as well.
        $copy = new DatabaseCopy(DB::connection()->getPdo(), $sqlite, $file, $directory, $sqlite ? [] : array_map(fn ($row) => array_values((array) $row)[0], DB::select('SHOW TABLES')));
        $done = $copy->{$action}($cursor, fn () => microtime(true) - $start > 4);
        $steps[] = microtime(true) - $start;
    } while (! $done);

    $size = array_sum(array_map('filesize', glob($directory.'/*')));
    printf("%-8s %5.1f s in %d steps, the longest %.1f s, memory %d MB, %d MB on the disk\n", $action, array_sum($steps), count($steps), max($steps), memory_get_peak_usage(true) / 1048576, $size / 1048576);
}

array_map('unlink', glob($directory.'/*'));
