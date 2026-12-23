<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Schemas\Components\Component;
use Modules\Content\Field;

/**
 * Вид поля. Модуль добавляет свой так:
 *
 *   $hooks->addFilter('content-types.fields', fn (array $types) => [...$types, new ColorField]);
 */
abstract class FieldType
{
    /** Короткий ключ, который хранится в описании типа: "text". */
    abstract public function key(): string;

    abstract public function label(): string;

    /** Поле формы в админке. */
    abstract public function component(string $name, Field $field): FormField;

    /**
     * Правила Laravel для настроек поля. Настройки, которых здесь нет, запрещены.
     *
     * @return array<string, mixed>
     */
    public function settingsRules(): array
    {
        return [];
    }

    /**
     * Поля формы для этих настроек.
     *
     * @return array<int, Component>
     */
    public function settingsForm(): array
    {
        return [];
    }

    /**
     * Приводит проверенные настройки к виду, в котором они хранятся.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function cleanSettings(array $settings): array
    {
        return array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== false);
    }

    /** Значение из формы или API в виде для хранения. Пустое значение: null. */
    public function clean(mixed $value, Field $field): mixed
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    /** Значение для шаблона: дата, файл, число. */
    public function value(mixed $stored, Field $field): mixed
    {
        return $stored;
    }

    /** Готовый HTML для запасного шаблона. Всё, кроме самого HTML-поля, экранируется. */
    public function render(mixed $value, Field $field): string
    {
        return is_scalar($value) ? e((string) $value) : '';
    }

    /** Обычный текст для поиска по сайту. */
    public function searchText(mixed $stored, Field $field): string
    {
        return '';
    }
}
