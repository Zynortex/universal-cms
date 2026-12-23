<?php

namespace Modules\Content\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Content\Field;
use Modules\Content\InvalidSchema;
use Modules\Content\Types;

class ContentType extends Model
{
    protected $fillable = ['key', 'slug', 'title', 'singular', 'icon', 'has_archive', 'per_page', 'fields'];

    /** @var array<string, Field>|null */
    protected ?array $fieldObjects = null;

    /** Описание, из которого сделаны объекты: после refresh() или update() оно другое. */
    protected ?string $fieldSource = null;

    protected function casts(): array
    {
        return ['has_archive' => 'boolean', 'per_page' => 'integer', 'fields' => 'array', 'schema_version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (ContentType $type) {
            // На ключ опираются записи, права и шаблоны тем.
            $type->key = $type->getOriginal('key');

            if ($type->isDirty('fields')) {
                $type->fields = self::keepMissing($type->fields, (array) $type->getOriginal('fields'));
                $type->schema_version++;
            }
        });

        static::deleting(function (ContentType $type) {
            if ($count = $type->entries()->count()) {
                throw new InvalidSchema(__('content::content.types.has_entries', ['count' => $count]));
            }
        });

        static::saved(function (ContentType $type) {
            app(Types::class)->flush();

            if ($type->wasChanged('fields') && self::indexedKeys($type->fields) !== self::indexedKeys((array) json_decode((string) $type->getPrevious()['fields'], true))) {
                $type->reindex();
            }
        });
        static::deleted(fn () => app(Types::class)->flush());
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'type', 'key');
    }

    /** @return array<string, Field> поля, с которыми работают админка и сайт: ключ => поле */
    public function activeFields(): array
    {
        return array_filter($this->allFields(), fn (Field $field) => $field->isActive());
    }

    /** @return array<string, Field> вместе со скрытыми полями */
    public function allFields(): array
    {
        $source = $this->attributes['fields'] ?? null;

        if ($this->fieldObjects === null || $this->fieldSource !== $source) {
            $this->fieldObjects = [];
            $this->fieldSource = $source;

            foreach ($this->fields ?? [] as $data) {
                $this->fieldObjects[$data['key']] = Field::fromArray($data);
            }
        }

        return $this->fieldObjects;
    }

    /** Строит индекс всех записей типа: нужно, когда поле отметили для фильтров. */
    public function reindex(): void
    {
        $this->entries()->chunkById(200, fn ($entries) => $entries->each->reindex());
    }

    /** @return array<int, string> */
    protected static function indexedKeys(array $fields): array
    {
        $keys = array_map(fn (array $data) => ($field = Field::fromArray($data))->isActive() && $field->isIndexed() ? $field->key : null, $fields);
        $keys = array_values(array_filter($keys));
        sort($keys);

        return $keys;
    }

    public function permission(): string
    {
        return "entries.{$this->key}.manage";
    }

    public function url(): string
    {
        return url($this->slug);
    }

    /**
     * Поле, которое убрали из формы, становится скрытым: его данные остаются в записях. То же внутри повторителя.
     *
     * @param  array<int, array<string, mixed>>  $new
     * @param  array<int, array<string, mixed>>  $old
     * @return array<int, array<string, mixed>>
     */
    protected static function keepMissing(array $new, array $old): array
    {
        $old = array_column($old, null, 'key');

        foreach ($new as $index => $field) {
            if (isset($field['settings']['fields'], $old[$field['key']]['settings']['fields'])) {
                $new[$index]['settings']['fields'] = self::keepMissing($field['settings']['fields'], $old[$field['key']]['settings']['fields']);
            }
        }

        $missing = array_diff_key($old, array_column($new, null, 'key'));

        return [...$new, ...array_values(array_map(fn (array $field) => ['removed' => true] + $field, $missing))];
    }
}
