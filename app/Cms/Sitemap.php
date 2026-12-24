<?php

namespace App\Cms;

use App\Cms\Content\Rows;
use Illuminate\Database\Eloquent\Collection;

/**
 * Адреса для sitemap.xml. Небольшой сайт отдаёт их одним файлом, большой: оглавление и части по номерам записей.
 *
 * Часть называется "источник.язык.номер". Номер считается от ключа записи, а не от её места в списке,
 * поэтому новая запись не сдвигает остальные и поисковик перечитывает только изменившуюся часть.
 */
class Sitemap
{
    /** Записей в одной части. Протокол разрешает 50 000 адресов, но столько не поместится в память дешёвого хостинга. */
    public const PART = 5000;

    protected const CHUNK = 500;

    public function __construct(protected Hooks $hooks, protected Locales $locales) {}

    /** @return array<int, string>|null названия частей или null: всё помещается в один файл */
    public function parts(int $size = self::PART): ?array
    {
        $parts = [];
        $total = 0;

        foreach (array_keys($this->locales->languages()) as $locale) {
            foreach ($this->locales->within($locale, fn () => $this->count($size)) as $name => $counts) {
                foreach ($counts as $number => $count) {
                    $parts[] = "{$name}.{$locale}.{$number}";
                    $total += $count;
                }
            }
        }

        $others = count($this->others());

        return $total + $others <= $size ? null : [...array_map(strval(...), range(1, (int) ceil($others / $size))), ...$parts];
    }

    /**
     * Все адреса сайта сразу. Только для небольшого сайта, см. parts().
     *
     * @return array<int, array{loc: string, lastmod?: mixed}>
     */
    public function all(int $size = self::PART): array
    {
        $urls = [];

        foreach (array_keys($this->locales->languages()) as $locale) {
            $urls = [...$urls, ...$this->locales->within($locale, function () use ($size): array {
                $own = [['loc' => url('/')]];

                foreach ($this->count($size) as $name => $counts) {
                    foreach (array_keys($counts) as $number) {
                        $own = [...$own, ...$this->read($name, $number, $size)];
                    }
                }

                return $this->hooks->filter('sitemap.urls', $own);
            })];
        }

        return $this->unique($urls);
    }

    /** @return array<int, array{loc: string, lastmod?: mixed}> адреса одной части, пусто: такой части нет */
    public function part(string $part, int $size = self::PART): array
    {
        if (ctype_digit($part) && (int) $part > 0) {
            return array_slice($this->others(), ((int) $part - 1) * $size, $size);
        }

        if (! preg_match('/^(.+)\.([\w-]+)\.(\d{1,12})$/D', $part, $match) || ! $this->locales->isEnabled($match[2])) {
            return [];
        }

        return $this->locales->within($match[2], function () use ($match, $size): array {
            $urls = array_filter($this->read($match[1], (int) $match[3], $size), fn (array $url) => $url['loc'] !== url('/'));

            // Модуль может убрать чужой адрес или поправить дату. Адреса, которые он добавил сам, лежат в отдельной части.
            $own = array_column($urls, 'loc', 'loc');

            return array_values(array_filter($this->hooks->filter('sitemap.urls', array_values($urls)), fn (array $url) => isset($own[$url['loc']])));
        });
    }

    /** @return array<int, array{loc: string, lastmod?: mixed}> главные страницы и адреса из фильтра "sitemap.urls" */
    protected function others(): array
    {
        $urls = [];

        foreach (array_keys($this->locales->languages()) as $locale) {
            $urls = [...$urls, ...$this->locales->within($locale, fn () => $this->hooks->filter('sitemap.urls', [['loc' => url('/')]]))];
        }

        return $this->unique($urls);
    }

    /** @return array<string, SitemapSource> */
    protected function sources(): array
    {
        return $this->hooks->filter('sitemap.sources', []);
    }

    /** @return array<string, array<int, int>> источник => номер части => сколько в ней записей */
    protected function count(int $size): array
    {
        $result = [];

        foreach ($this->sources() as $name => $source) {
            $query = ($source->query)()->reorder();
            $key = $query->getQuery()->getGrammar()->wrap($query->getModel()->getQualifiedKeyName());

            // Деление нацело базы понимают по-разному, а вычитание остатка одинаково.
            $result[$name] = Rows::light($query)
                ->selectRaw("({$key} - {$key} % {$size}) / {$size} as part, count(*) as urls")
                ->groupByRaw('part')->orderByRaw('part')->get()
                ->mapWithKeys(fn (object $row) => [(int) $row->part => (int) $row->urls])->all();
        }

        return $result;
    }

    /** @return array<int, array{loc: string, lastmod: mixed}> */
    protected function read(string $name, int $number, int $size): array
    {
        $source = $this->sources()[$name] ?? null;

        if (! $source) {
            return [];
        }

        $urls = [];
        $query = ($source->query)()->reorder();
        $model = $query->getModel();

        $query->select($query->qualifyColumns([$model->getKeyName(), ...$source->columns, ...($model->usesTimestamps() ? [$model->getUpdatedAtColumn()] : [])]))
            ->whereBetween($model->getQualifiedKeyName(), [$number * $size, ($number + 1) * $size - 1])
            ->chunkById(self::CHUNK, function (Collection $models) use (&$urls): void {
                foreach ($models as $model) {
                    $urls[] = ['loc' => $model->url(), 'lastmod' => $model->getAttribute((string) $model->getUpdatedAtColumn())];
                }
            }, $model->getQualifiedKeyName(), $model->getKeyName());

        return $urls;
    }

    /**
     * @param  array<int, array{loc: string, lastmod?: mixed}>  $urls
     * @return array<int, array{loc: string, lastmod?: mixed}>
     */
    protected function unique(array $urls): array
    {
        $seen = [];

        foreach ($urls as $url) {
            $seen[$url['loc']] ??= $url;
        }

        return array_values($seen);
    }
}
