<?php

namespace App\Cms\Content;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Индекс слов для поиска на большом сайте.
 *
 * Пока записей одного вида мало, база просматривает тексты сама и индекса нет. Когда их становится больше BIG,
 * CMS собирает индекс порциями: после ответа на поисковый запрос и по cron. До конца этой работы сайт ищет по-старому.
 *
 * По индексу слово находится с начала: "ремонт" найдёт "ремонтный", но не "авиаремонт". Индекс только предлагает
 * записи, окончательно их проверяет SearchQuery.
 */
class SearchIndex
{
    /** С какого числа записей одного вида нужен индекс. */
    public const BIG = 2000;

    /** Слово встречается чаще: быстрее идти по записям от новых к старым, чем читать такой список. */
    protected const FREQUENT = 2000;

    protected const CHUNK = 100;

    /** MySQL не индексирует слова длиннее 84 знаков. */
    protected const WORD = 60;

    /** @var array<string, class-string<Model>> таблица => модель с трейтом Searchable */
    protected array $models = [];

    protected ?bool $available = null;

    /** @param  class-string<Model>  $model */
    public function add(string $model): void
    {
        $this->models[(new $model)->getTable()] = $model;
    }

    /**
     * Номера записей, в которых есть все слова. null: искать надо без индекса.
     *
     * @param  array<int, string>  $words
     * @return array<int, int>|null
     */
    public function find(Model $model, array $words): ?array
    {
        $source = $model->getTable();

        if (! isset($this->models[$source]) || ! $this->isAvailable()) {
            return null;
        }

        $state = $this->state($source);

        if (! $state && ! $this->isBig($model)) {
            return null;
        }

        if (! $state?->ready || $model->newQueryWithoutScopes()->toBase()->max($model->getKeyName()) > $state->position) {
            defer(fn () => $this->fill(10), 'search-index');

            return null;
        }

        $tokens = $this->tokens($source, implode(' ', $words));

        if ($tokens === []) {
            return null;
        }

        $query = DB::table('search_index')->where('source', $source);
        // Условие стоит в этом запросе одно: вложенный в другой запрос, такой поиск занимает у MySQL минуты.
        $this->sqlite()
            ? $query->whereRaw('id in (select rowid from search_words where search_words match ?)', [implode(' ', array_map(fn (string $token) => "\"{$token}\"*", $tokens))])
            : $query->whereRaw('match(words) against (? in boolean mode)', [implode(' ', array_map(fn (string $token) => "+{$token}*", $tokens))]);
        $ids = $query->limit(self::FREQUENT + 1)->pluck('record_id')->all();

        return count($ids) > self::FREQUENT ? null : $ids;
    }

    /** Запись сохранили. Вида, для которого индекса нет, это не касается. */
    public function update(Model $model): void
    {
        $source = $model->getTable();
        $state = isset($this->models[$source]) && $this->isAvailable() ? $this->state($source) : null;

        if (! $state) {
            return;
        }

        // Запись могли прочитать не целиком, тогда части слов в ней нет.
        $whole = array_diff($model->searchColumns(), array_keys($model->getAttributes())) === [] ? $model : $model->newQueryWithoutScopes()->findOrFail($model->getKey());
        $this->write($source, [$whole]);

        // Перед этой записью могли появиться другие, добавленные прямо в базу: их дочитает fill().
        $key = $model->getKeyName();
        $isNext = $state->ready && $model->getKey() > $state->position
            && $model->newQueryWithoutScopes()->where($key, '>', $state->position)->where($key, '<', $model->getKey())->doesntExist();
        $isNext && DB::table('search_sources')->where('source', $source)->update(['position' => $model->getKey()]);
    }

    public function forget(Model $model): void
    {
        if (isset($this->models[$model->getTable()]) && $this->isAvailable()) {
            DB::table('search_index')->where('source', $model->getTable())->where('record_id', $model->getKey())->delete();
        }
    }

    /** Собирает индекс дальше. Останавливается, когда прошло столько секунд. */
    public function fill(int $seconds): void
    {
        if (! $this->isAvailable()) {
            return;
        }

        $end = microtime(true) + $seconds;

        Cache::lock('search-index', $seconds + 30)->get(function () use ($end): void {
            foreach ($this->models as $source => $class) {
                $model = new $class;

                if (! $this->state($source)) {
                    if (! $this->isBig($model)) {
                        continue;
                    }

                    DB::table('search_sources')->insertOrIgnore(['source' => $source]);
                }

                while (microtime(true) < $end) {
                    if (! $this->fillNext($model)) {
                        break;
                    }
                }
            }
        });
    }

    /** @return bool есть ли что делать дальше */
    protected function fillNext(Model $model): bool
    {
        $source = $model->getTable();
        $state = $this->state($source);
        /** @var Collection<int, Model> $models */
        $models = $model->newQueryWithoutScopes()->select([$model->getKeyName(), ...$model->searchColumns()])
            ->where($model->getKeyName(), '>', $state->position)->orderBy($model->getKeyName())->limit(self::CHUNK)->get();

        if ($models->isEmpty()) {
            $state->ready || DB::table('search_sources')->where('source', $source)->update(['ready' => true]);

            return false;
        }

        DB::transaction(function () use ($source, $models): void {
            $this->write($source, $models->all());
            DB::table('search_sources')->where('source', $source)->update(['position' => $models->last()->getKey()]);
        });

        return true;
    }

    /** @param  array<int, Model>  $models */
    protected function write(string $source, array $models): void
    {
        $rows = array_map(fn (Model $model) => [
            'source' => $source,
            'record_id' => $model->getKey(),
            'words' => implode(' ', $this->tokens($source, SearchQuery::fold(implode(' ', array_map(fn (string $column) => SearchQuery::plain($model->getAttributes()[$column] ?? null), $model->searchColumns()))))),
        ], $models);

        // Не upsert: если в нём есть и новые, и старые строки, MySQL 8.4 теряет слова новых.
        DB::transaction(function () use ($source, $rows): void {
            DB::table('search_index')->where('source', $source)->whereIn('record_id', array_column($rows, 'record_id'))->delete();
            DB::table('search_index')->insert($rows);
        }, 3);
    }

    /**
     * Слова без повторов. Апостроф выбрасываем: он делил бы узбекские слова на части.
     *
     * Каждое слово начинается с приставки. MySQL пропускает короткие слова и английские предлоги, а с приставкой берёт все.
     * У каждого вида записей она своя, поэтому поиск по страницам не перебирает сто тысяч квартир с тем же словом.
     *
     * @return array<int, string>
     */
    protected function tokens(string $source, string $folded): array
    {
        $prefix = 'z'.substr(hash('crc32b', $source), 0, 3);
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', str_replace("'", '', $folded), $words);

        return array_values(array_unique(array_map(fn (string $word) => $prefix.mb_substr($word, 0, self::WORD), $words[0])));
    }

    /** @return object{source: string, position: int, ready: bool}|null */
    protected function state(string $source): ?object
    {
        return DB::table('search_sources')->where('source', $source)->first();
    }

    protected function isBig(Model $model): bool
    {
        return Rows::light($model->newQueryWithoutScopes()->select($model->getKeyName()))->orderBy($model->getKeyName())->offset(self::BIG)->limit(1)->exists();
    }

    /** Есть ли таблицы: файлы новой версии появляются на сайте раньше, чем миграции, а в сборке SQLite может не быть FTS5. */
    protected function isAvailable(): bool
    {
        return $this->available ??= DB::connection()->getSchemaBuilder()->hasTable('search_sources')
            && (! $this->sqlite() || DB::table('sqlite_master')->where('name', 'search_words')->exists());
    }

    protected function sqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }
}
