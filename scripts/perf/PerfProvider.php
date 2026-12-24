<?php

namespace Perf;

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Only for measurements, measure.sh puts it into a copy of the CMS. Writes the time, the memory and the queries of every
 * request to storage/perf.jsonl, signs in the first user when asked, and answers /_perf/{name} with a query from a theme.
 */
class PerfProvider extends ServiceProvider
{
    /** @var array<string, string> what a theme or a module may ask for */
    public const QUERIES = [
        'latest' => "cms_entries('flat')->limit(12)->get()",
        'filter-select' => "cms_entries('flat')->where('city', 'samarkand')->limit(12)->get()",
        'filter-range-order' => "cms_entries('flat')->where('price', '<', 900000)->orderBy('price')->limit(12)->get()",
        'filter-three' => "cms_entries('flat')->where('city', 'samarkand')->where('is_new', true)->where('area', '>', 100)->orderBy('price')->limit(12)->get()",
        'order-desc' => "cms_entries('flat')->orderBy('price', 'desc')->limit(12)->get()",
        'order-title' => "cms_entries('flat')->orderBy('title')->limit(12)->get()",
        'not-equal' => "cms_entries('flat')->where('city', '!=', 'samarkand')->limit(12)->get()",
        'upcoming' => "cms_entries('event')->where('starts_at', '>=', now())->orderBy('starts_at')->limit(12)->get()",
        'count' => "cms_entries('flat')->where('city', 'samarkand')->count()",
        'paginate' => "cms_entries('flat')->where('city', 'samarkand')->paginate(12)",
    ];

    public function boot(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = [round($query->time, 1), $query->sql];
        });

        register_shutdown_function(function () use (&$queries): void {
            $error = error_get_last();
            usort($queries, fn (array $a, array $b) => $b[0] <=> $a[0]);
            file_put_contents(storage_path('perf.jsonl'), json_encode([
                'url' => rawurldecode($_SERVER['REQUEST_URI'] ?? ''), 'status' => http_response_code(),
                'ms' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 1), 'mb' => round(memory_get_peak_usage(true) / 1048576, 1),
                'queries' => count($queries), 'db' => round(array_sum(array_column($queries, 0)), 1),
                'slowest' => array_map(fn (array $query) => $query[0].' ms '.mb_substr($query[1], 0, 400), array_slice($queries, 0, 3)),
                'error' => $error && $error['type'] === E_ERROR ? mb_substr($error['message'], 0, 200) : null,
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n", FILE_APPEND);
        });

        $this->app->make(Kernel::class)->prependMiddleware(SignIn::class);

        Route::get('_perf/{name}', function (string $name): string {
            $result = eval('return '.self::QUERIES[$name].';');

            return (string) (is_countable($result) ? count($result) : $result);
        });
    }
}

class SignIn
{
    public function handle(Request $request, callable $next): mixed
    {
        $request->headers->has('X-Perf-Admin') && Auth::setUser(User::query()->first());

        return $next($request);
    }
}
