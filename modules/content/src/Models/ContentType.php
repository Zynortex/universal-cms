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
                $type->keepMissingFields((array) $type->getOriginal('fields'));
                $type->schema_version++;
            }
        });

        static::deleting(function (ContentType $type) {
            if ($count = $type->entries()->count()) {
                throw new InvalidSchema(__('content::content.types.has_entries', ['count' => $count]));
            }
        });

        static::saved(fn () => app(Types::class)->flush());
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
        if ($this->fieldObjects === null) {
            $this->fieldObjects = [];

            foreach ($this->fields ?? [] as $data) {
                $this->fieldObjects[$data['key']] = Field::fromArray($data);
            }
        }

        return $this->fieldObjects;
    }

    public function setAttribute($key, $value): mixed
    {
        if ($key === 'fields') {
            $this->fieldObjects = null;
        }

        return parent::setAttribute($key, $value);
    }

    public function permission(): string
    {
        return "entries.{$this->key}.manage";
    }

    public function url(): string
    {
        return url($this->slug);
    }

    /** Поле, которое убрали из формы, становится скрытым: его данные остаются в записях. */
    protected function keepMissingFields(array $old): void
    {
        $keys = array_column($this->fields, 'key');
        $missing = array_filter($old, fn (array $field) => ! in_array($field['key'], $keys, true));

        if ($missing) {
            $this->fields = [...$this->fields, ...array_values(array_map(fn (array $field) => ['removed' => true] + $field, $missing))];
        }
    }
}
