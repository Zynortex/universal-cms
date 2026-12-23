<?php

namespace Modules\Content\Fields;

use Carbon\CarbonInterface;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Carbon;
use Modules\Content\Field;
use Throwable;

class DateField extends FieldType
{
    public function key(): string
    {
        return 'date';
    }

    public function label(): string
    {
        return __('content::content.kinds.date');
    }

    public function settingsRules(): array
    {
        return ['time' => ['nullable', 'boolean']];
    }

    public function settingsForm(): array
    {
        return [Toggle::make('time')->label(__('content::content.settings.time'))];
    }

    public function cleanSettings(array $settings): array
    {
        return filter_var($settings['time'] ?? false, FILTER_VALIDATE_BOOLEAN) ? ['time' => true] : [];
    }

    public function component(string $name, Field $field): FormField
    {
        return $field->setting('time') ? DateTimePicker::make($name)->seconds(false) : DatePicker::make($name);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return $this->parse($value)?->format($field->setting('time') ? 'Y-m-d H:i:s' : 'Y-m-d');
    }

    public function value(mixed $stored, Field $field): mixed
    {
        return $this->parse($stored);
    }

    public function render(mixed $value, Field $field): string
    {
        return $value instanceof CarbonInterface
            ? e($value->translatedFormat(__('content::content.formats.'.($field->setting('time') ? 'datetime' : 'date'))))
            : '';
    }

    protected function parse(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function indexColumn(): ?string
    {
        return 'v_date';
    }
}
