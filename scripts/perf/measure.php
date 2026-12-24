<?php

/*
 * Opens the pages of a big site through PHP's own web server under the limits of cheap hosting (128 MB, 30 seconds) and
 * prints the median and the worst time, the peak of memory and the database share: php scripts/perf/measure.php [filter]
 * Run it only in a copy made by measure.sh.
 */

$filter = $argv[1] ?? '';
$root = getcwd();
$log = $root.'/storage/perf.jsonl';
$port = 9100 + crc32($root) % 800;
$q = rawurlencode(...);
$urls = [
    'home' => '/',
    'home uz' => '/uz',
    'blog, page 1' => '/blog',
    'blog, page 1500' => '/blog?page=1500',
    'blog category' => '/blog/category/category-1',
    'post' => '/blog/post-1001',
    'page' => '/page-777',
    'flats, page 1' => '/flats',
    'flats, page 4000' => '/flats?page=4000',
    'flat' => '/flats/flat-1003',
    'events uz' => '/uz/events',
    'feed' => '/blog/feed',
    'missing' => '/no-such-page',
    'search: common word' => '/search?q='.$q('ремонт'),
    'search: two words' => '/search?q='.$q('тёплый балкон'),
    'search: rare word' => '/search?q='.$q('жемчужина'),
    'search: nothing' => '/search?q='.$q('абракадабра'),
    'search uz' => '/uz/search?q='.$q('ko‘prik'),
    'sitemap' => '/sitemap.xml',
    'sitemap, posts' => '/sitemap.xml?part=posts.en.1',
    'sitemap, flats' => '/sitemap.xml?part=entries-flat.en.5',
    'sitemap, flats uz' => '/sitemap.xml?part=entries-flat.uz.5',
    'api posts' => '/api/v1/posts',
    'api posts, 100 on page 150' => '/api/v1/posts?per_page=100&page=150',
    'api post' => '/api/v1/posts/post-1001',
    'api flats' => '/api/v1/entries/flat',
    'api flats, 100 on page 500' => '/api/v1/entries/flat?per_page=100&page=500',
    'api pages' => '/api/v1/pages',
    ...array_combine(array_map(fn ($n) => 'cms_entries '.$n, $names = ['latest', 'filter-select', 'filter-range-order', 'filter-three', 'order-desc', 'order-title', 'not-equal', 'upcoming', 'count', 'paginate']), array_map(fn ($n) => '/_perf/'.$n, $names)),
    'admin: dashboard' => '/admin',
    'admin: posts' => '/admin/posts',
    'admin: posts, search' => '/admin/posts?search='.$q('жемчужина'),
    'admin: posts, by title' => '/admin/posts?sort=title:asc',
    'admin: post' => '/admin/posts/1001/edit',
    'admin: pages' => '/admin/pages',
    'admin: flats' => '/admin/entries/flat',
    'admin: flats, search' => '/admin/entries/flat?search='.$q('жемчужина'),
    'admin: flats, by price' => '/admin/entries/flat?sort=field_price:asc',
    'admin: flats, by date' => '/admin/entries/flat?sort=published_at:desc',
    'admin: flat' => '/admin/entries/flat/1001/edit',
    'admin: event with a link' => '/admin/entries/event/60101/edit',
    'admin: settings' => '/admin/settings',
    'admin: media' => '/admin/media',
];

$server = null;
$serve = function () use (&$server, $root, $port): void {
    // A page that runs out of memory may take the server with it.
    if ($server && proc_get_status($server)['running']) {
        return;
    }

    $server = proc_open([PHP_BINARY, '-d', 'opcache.memory_consumption=128', '-d', 'opcache.max_accelerated_files=20000', '-d', 'memory_limit=128M', '-d', 'max_execution_time=30',
        '-S', '127.0.0.1:'.$port, '-t', $root.'/public', $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', $root.'/storage/server.log', 'a']], $pipes, $root.'/public');
    usleep(700000);
};
register_shutdown_function(function () use (&$server): void {
    proc_terminate($server);
});

$get = function (string $url) use ($port, $log, $serve): array {
    $serve();
    @unlink($log);
    $curl = curl_init('http://127.0.0.1:'.$port.$url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 100, CURLOPT_HTTPHEADER => str_starts_with($url, '/admin') ? ['X-Perf-Admin: 1'] : []]);
    $body = (string) curl_exec($curl);
    $total = curl_getinfo($curl, CURLINFO_TOTAL_TIME) * 1000;

    for ($n = 0; $n < 50 && ! is_file($log); $n++) {
        usleep(10000);
    }

    $lines = is_file($log) ? file($log) : [];

    return ['total' => $total, 'size' => strlen($body), 'code' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE)] + (array) json_decode((string) end($lines), true) + ['mb' => 0, 'queries' => 0, 'db' => 0, 'error' => 'no answer', 'slowest' => []];
};

array_map($get, ['/', '/blog', '/admin', '/admin/posts']);
$results = [];
printf("%-32s %5s %8s %8s %8s %7s %4s  %s\n", '', 'code', 'median', 'worst', 'db', 'memory', 'sql', 'slowest query');

foreach ($urls as $name => $url) {
    if ($filter !== '' && ! preg_match('~'.$filter.'~', $name)) {
        continue;
    }

    $runs = [$get($url)];

    // A page that takes seconds does not need many runs to be called slow.
    for ($n = 0; $n < ($runs[0]['total'] > 5000 ? 0 : ($runs[0]['total'] > 1500 ? 2 : 6)); $n++) {
        $runs[] = $get($url);
    }

    count($runs) > 1 && array_shift($runs);
    usort($runs, fn (array $a, array $b) => $a['total'] <=> $b['total']);
    $times = array_column($runs, 'total');
    $last = $runs[intdiv(count($runs), 2)];
    $results[$name] = ['code' => $last['code'], 'median' => round($times[intdiv(count($times), 2)]), 'worst' => round(end($times)), 'db' => round($last['db']), 'mb' => $last['mb'], 'queries' => $last['queries'], 'size' => $last['size'], 'error' => $last['error'] ?? null, 'slowest' => $last['slowest']];
    printf("%-32s %5d %6d ms %5d ms %5d ms %4d MB %4d  %s\n", $name, $last['code'], $results[$name]['median'], $results[$name]['worst'], $last['db'], $last['mb'], $last['queries'], $last['error'] ?? ($results[$name]['median'] > 200 ? mb_substr($last['slowest'][0] ?? '', 0, 150) : ''));
}

file_put_contents($root.'/storage/perf-results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
