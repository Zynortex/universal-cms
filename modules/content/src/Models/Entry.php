<?php

namespace Modules\Content\Models;

use App\Cms\Content\Translatable;
use App\Cms\Hooks;
use App\Models\Media;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Content\Field;
use Modules\Content\Fields\HtmlField;
use Modules\Content\Fields\ImagesField;
use Modules\Content\Fields\TextareaField;
use Modules\Content\MediaPool;
use Modules\Content\Types;

/**
 * Запись своего типа. В шаблоне темы:
 *
 *   {{ $entry->title }}  {{ $entry->field('price') }}  {{ $entry->url() }}
 */
class Entry extends Model
{
    use Translatable;

    protected $table = 'content_entries';

    protected $fillable = ['type', 'title', 'slug', 'status', 'published_at', 'data', 'meta_title', 'meta_description', 'user_id'];

    /**
     * Данные из базы, уже переведённые в новый вид поля. Пока идёт перевод, они не совпадают с getOriginal('data').
     *
     * @var array<string, mixed>|null
     */
    protected ?array $upgraded = null;

    protected $attributes = ['status' => 'draft', 'data' => '{}'];

    /** @return array<string, string> статус => название */
    public static function statuses(): array
    {
        return [
            'draft' => __('content::content.statuses.draft'),
            'published' => __('content::content.statuses.published'),
        ];
    }

    protected function casts(): array
    {
        return ['data' => 'array', 'published_at' => 'datetime', 'schema_version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::retrieved(fn (Entry $entry) => $entry->upgrade());

        static::saving(function (Entry $entry) {
            if ($entry->status === 'published' && ! $entry->published_at) {
                $entry->published_at = now();
            }

            app(Hooks::class)->fire('entry.saving', $entry);
            $entry->normalize();
        });

        static::deleted(fn (Entry $entry) => app(Hooks::class)->fire('entry.deleted', $entry));
    }

    /** Запись и всё, что из неё строится, сохраняются вместе. Событие "entry.saved" приходит уже после этого. */
    public function save(array $options = []): bool
    {
        $saved = DB::transaction(function () use ($options): bool {
            $saved = parent::save($options);

            if ($saved) {
                $this->reindex();
            }

            return $saved;
        });

        if ($saved) {
            $this->upgraded = null;
            app(Hooks::class)->fire('entry.saved', $this);
        }

        return $saved;
    }

    /** Опубликованные записи, дата публикации которых уже наступила. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now())->inLanguage();
    }

    public function scopeOfType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function contentType(): ?ContentType
    {
        return app(Types::class)->find((string) $this->type);
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at?->isPast();
    }

    public function url(): string
    {
        return url(($this->contentType()->slug ?? $this->type).'/'.$this->slug);
    }

    /** Значение поля, готовое для шаблона. Для скрытого или неизвестного поля null: из-за него сайт не должен падать. */
    public function field(string $key): mixed
    {
        $field = $this->contentType()?->activeFields()[$key] ?? null;

        return $field?->kind()->value($this->data[$key] ?? null, $field);
    }

    /**
     * Заполненные поля для запасного шаблона. inList: только те, что отмечены для карточки в списке; картинка идёт отдельно, см. cover().
     *
     * @return array<int, array{field: Field, html: string}>
     */
    public function rendered(bool $inList = false): array
    {
        $rows = [];

        foreach ($this->contentType()?->activeFields() ?? [] as $key => $field) {
            if ($inList && (! $field->list || $field->kind() instanceof ImagesField)) {
                continue;
            }

            $value = $this->field($key);
            $html = $value === null ? '' : $field->kind()->render($value, $field);

            if (trim($html) !== '') {
                $rows[] = ['field' => $field, 'html' => $html];
            }
        }

        return $rows;
    }

    /**
     * Перестраивает запись после изменения типа: индекс, текст для поиска, данные. Дату изменения и события не трогает.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function rewrite(?array $data = null): void
    {
        $this->data = $data ?? $this->data ?? [];
        $this->search_text = $this->searchText();
        DB::table('content_entries')->where('id', $this->getKey())->update(Arr::only($this->getAttributes(), ['data', 'search_text', 'schema_version']));
        $this->reindex();
    }

    /** Первая картинка записи: для соцсетей и, если поле отмечено для списка, для карточки. */
    public function cover(bool $inList = false): ?Media
    {
        foreach ($this->contentType()?->activeFields() ?? [] as $key => $field) {
            if (! $field->kind() instanceof ImagesField || ($inList && ! $field->list)) {
                continue;
            }

            $image = collect([$this->field($key)])->flatten()->filter()->first();

            if ($image) {
                return $image;
            }
        }

        return null;
    }

    /** Короткое описание: для поисковиков или из первого текстового поля. */
    public function summary(int $length = 160): string
    {
        if ($this->meta_description) {
            return $this->meta_description;
        }

        foreach ($this->contentType()?->activeFields() ?? [] as $key => $field) {
            if ($field->kind() instanceof TextareaField || $field->kind() instanceof HtmlField) {
                $text = trim((string) preg_replace('/\s+/u', ' ', $field->kind()->searchText($this->data[$key] ?? null, $field)));

                if ($text !== '') {
                    return Str::limit($text, $length, '…', preserveWords: true);
                }
            }
        }

        return '';
    }

    /** Строит индекс записи заново из её данных. */
    public function reindex(): void
    {
        DB::table('content_entry_index')->where('entry_id', $this->getKey())->delete();
        $rows = [];

        foreach ($this->contentType()?->activeFields() ?? [] as $key => $field) {
            if (! $field->isIndexed()) {
                continue;
            }

            foreach ($field->kind()->indexValues($this->data[$key] ?? null, $field) as $value) {
                $rows[] = [
                    'entry_id' => $this->getKey(), 'type' => $this->type, 'field' => $key, 'v_string' => null, 'v_number' => null, 'v_date' => null,
                    $field->kind()->indexColumn() => is_string($value) ? mb_substr($value, 0, 191) : $value,
                ];
            }
        }

        if ($rows) {
            DB::table('content_entry_index')->insert($rows);
        }
    }

    /**
     * Загружает картинки списка записей одним запросом.
     *
     * @template T of iterable<Entry>
     *
     * @param  T  $entries
     * @return T
     */
    public static function preload(iterable $entries): iterable
    {
        $ids = [];

        foreach ($entries as $entry) {
            foreach ($entry->contentType()?->activeFields() ?? [] as $key => $field) {
                array_push($ids, ...$field->kind()->mediaIds($entry->data[$key] ?? null, $field));
            }
        }

        app(MediaPool::class)->load($ids);

        return $entries;
    }

    public function translatable(): array
    {
        return ['title', 'slug', 'data', 'meta_title', 'meta_description'];
    }

    /** @return array<string, Field> поля, у которых на каждом языке свой текст */
    public function translatableFields(): array
    {
        return array_filter($this->contentType()?->activeFields() ?? [], fn (Field $field) => $field->kind()->isTranslatable($field));
    }

    /** Один и тот же адрес могут занимать записи разных типов. */
    protected function translatedNeighbours(): ?Builder
    {
        return static::query()->ofType((string) $this->type);
    }

    public function translationFormData(?Translation $translation): array
    {
        $values = $translation ? $this->translatedAttributes($translation) : ['title' => $this->title, 'data' => $this->data];
        $data = [];

        foreach ($this->translatableFields() as $key => $field) {
            $data[$key] = $field->kind()->clean($values['data'][$key] ?? null, $field->kind()->forTranslation($field));
        }

        return ['data' => $data] + $values;
    }

    protected function translatedAttributes(Translation $translation): array
    {
        $values = $translation->data ?? [];
        $stored = $this->untranslated['data'] ?? $this->attributes['data'] ?? '{}';
        $data = (array) json_decode($stored, true);

        foreach ($this->translatableFields() as $key => $field) {
            if (array_key_exists($key, $values['data'] ?? []) && ! $this->isBeingConverted($key, $values)) {
                $data[$key] = $field->kind()->localize($data[$key] ?? null, $values['data'][$key], $field);
            }
        }

        return [
            'data' => $data,
            'search_text' => $translation->search_text,
        ] + Arr::only($values + ['meta_title' => null, 'meta_description' => null], ['title', 'slug', 'meta_title', 'meta_description']);
    }

    /** Вид поля сменили, а до этого перевода очередь ещё не дошла. Обычный текст нельзя показать как HTML, поэтому пока виден основной язык. */
    protected function isBeingConverted(string $key, array $values): bool
    {
        $task = $this->contentType()?->task;

        return ($task['action'] ?? null) === 'convert' && $task['field'] === $key && ($values['version'] ?? 0) < $task['version'];
    }

    protected function cleanTranslation(array $values): array
    {
        $data = [];

        foreach ($this->translatableFields() as $key => $field) {
            if (array_key_exists($key, $values['data'] ?? [])) {
                $data[$key] = $field->kind()->clean($values['data'][$key], $field->kind()->forTranslation($field));
            }
        }

        return ['data' => $data, 'version' => (int) $this->contentType()?->schema_version]
            + array_map(fn ($value) => trim((string) $value) ?: null, Arr::except($values, 'data'));
    }

    protected function withoutUntranslated(array $data): array
    {
        $fields = $this->translatableFields();
        $data['data'] = array_filter($data['data'], fn ($value, string $key) => $value === null
            || $value !== $fields[$key]->kind()->clean($this->data[$key] ?? null, $fields[$key]->kind()->forTranslation($fields[$key])), ARRAY_FILTER_USE_BOTH);

        return $data;
    }

    protected function translationText(array $data): string
    {
        $copy = $this->original();
        $copy->localize(new Translation(['data' => $data]));

        return (string) $copy->searchText();
    }

    /** Перестраивает переводы вместе с записью, когда меняется тип. */
    public function rewriteTranslations(callable $change): void
    {
        foreach ($this->translations()->get() as $translation) {
            $data = $change($translation->data ?? []);
            $translation->update(['data' => $data, 'search_text' => $this->translationText($data) ?: null]);
        }
    }

    /** Чистит значения по описанию типа. Данные скрытых полей и полей выключенных модулей остаются как были. */
    protected function normalize(): void
    {
        $type = $this->contentType();

        if (! $type) {
            return;
        }

        $new = $this->data ?? [];
        $old = $this->upgraded ?? (array) $this->getOriginal('data');
        $data = array_diff_key($old, $type->activeFields());

        foreach ($type->activeFields() as $key => $field) {
            $value = $field->kind()->clean($new[$key] ?? null, $field, $old[$key] ?? null);

            if ($value !== null) {
                $data[$key] = $value;
            }
        }

        $this->data = $data;
        $this->schema_version = $type->schema_version;
        $this->search_text = $this->searchText();
    }

    protected function searchText(): ?string
    {
        $text = [];

        foreach ($this->contentType()?->activeFields() ?? [] as $key => $field) {
            $text[] = $field->kind()->searchText($this->data[$key] ?? null, $field);
        }

        return trim(implode("\n", array_filter($text))) ?: null;
    }

    /** Вид поля сменили, а до этой записи очередь ещё не дошла: читаем её уже в новом виде. */
    protected function upgrade(): void
    {
        $type = $this->contentType();
        $task = $type?->task;

        if (($task['action'] ?? null) !== 'convert' || ! isset($this->attributes['data'], $this->attributes['schema_version']) || $this->schema_version >= $task['version']) {
            return;
        }

        [$from, $to] = [$type->allFields()[$task['backup']], $type->allFields()[$task['field']]];
        $data = $this->data;
        $stored = $data[$to->key] ?? null;

        if ($stored !== null && $to->kind()) {
            $value = $to->kind()->convertFrom($stored, $from, $to);
            unset($data[$to->key]);
            $data[$value === null ? $from->key : $to->key] = $value ?? $stored;
        }

        $this->data = $this->upgraded = $data;
        $this->schema_version = $task['version'];
    }
}
