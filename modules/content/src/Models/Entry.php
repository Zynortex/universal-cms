<?php

namespace Modules\Content\Models;

use App\Cms\Hooks;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Modules\Content\Field;
use Modules\Content\MediaPool;
use Modules\Content\Types;

/**
 * Запись своего типа. В шаблоне темы:
 *
 *   {{ $entry->title }}  {{ $entry->field('price') }}  {{ $entry->url() }}
 */
class Entry extends Model
{
    protected $table = 'content_entries';

    protected $fillable = ['type', 'title', 'slug', 'status', 'published_at', 'data', 'meta_title', 'meta_description', 'user_id'];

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
            app(Hooks::class)->fire('entry.saved', $this);
        }

        return $saved;
    }

    /** Опубликованные записи, дата публикации которых уже наступила. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now());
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
     * Заполненные поля для запасного шаблона.
     *
     * @return array<int, array{field: Field, html: string}>
     */
    public function rendered(): array
    {
        $rows = [];

        foreach ($this->contentType()?->activeFields() ?? [] as $key => $field) {
            $value = $this->field($key);
            $html = $value === null ? '' : $field->kind()->render($value, $field);

            if (trim($html) !== '') {
                $rows[] = ['field' => $field, 'html' => $html];
            }
        }

        return $rows;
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

    /** Чистит значения по описанию типа. Данные скрытых полей и полей выключенных модулей остаются как были. */
    protected function normalize(): void
    {
        $type = $this->contentType();

        if (! $type) {
            return;
        }

        $new = $this->data ?? [];
        $old = (array) $this->getOriginal('data');
        $data = array_diff_key($old, $type->activeFields());
        $text = [];

        foreach ($type->activeFields() as $key => $field) {
            $value = $field->kind()->clean($new[$key] ?? null, $field, $old[$key] ?? null);
            $text[] = $field->kind()->searchText($value, $field);

            if ($value !== null) {
                $data[$key] = $value;
            }
        }

        $this->data = $data;
        $this->schema_version = $type->schema_version;
        $this->search_text = trim(implode("\n", array_filter($text))) ?: null;
    }
}
