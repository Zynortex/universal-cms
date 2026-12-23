<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Content\FieldTypes;
use Modules\Content\InvalidSchema;
use Modules\Content\TypeSchema;

/** Форма типа проходит ту же проверку, что и импорт. */
trait ChecksSchema
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function checkSchema(array $data): array
    {
        $kinds = app(FieldTypes::class);

        // От прежнего вида поля в форме могли остаться чужие настройки.
        $data['fields'] = array_values(array_map(function (array $field) use ($kinds): array {
            $allowed = array_unique(array_map(fn (string $key) => explode('.', $key)[0], array_keys($kinds->find((string) ($field['type'] ?? ''))?->settingsRules() ?? [])));
            $field['settings'] = Arr::only((array) ($field['settings'] ?? []), $allowed);

            return Arr::only($field, ['key', 'type', 'label', 'hint', 'required', 'settings']);
        }, $data['fields'] ?? []));

        try {
            return app(TypeSchema::class)->check($data);
        } catch (InvalidSchema $e) {
            throw ValidationException::withMessages(['data.fields' => $e->getMessage()]);
        }
    }
}
