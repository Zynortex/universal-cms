<?php

namespace Modules\Forms\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Заявка. Подписи полей хранятся вместе с ответами: форму могут изменить, а заявка должна читаться.
 *
 * @property array<int, array{key: string, type: string, label: string, value: string}> $data
 */
class Submission extends Model
{
    protected $table = 'form_submissions';

    protected $fillable = ['form_id', 'data', 'page_url', 'notify_error', 'read_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'datetime'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** Короткая строка для списка заявок. */
    public function summary(): string
    {
        $values = array_filter(array_map(
            fn (array $item) => in_array($item['type'], ['checkbox', 'consent'], true) ? '' : trim((string) $item['value']),
            $this->data ?? [],
        ));

        return mb_strimwidth(implode(' · ', $values), 0, 140, '…');
    }

    /** Текст для письма и Telegram. */
    public function asText(): string
    {
        return implode("\n", array_map(
            fn (array $item) => $item['label'].': '.(str_contains($item['value'], "\n") ? "\n" : '').($item['value'] === '' ? '—' : $item['value']),
            $this->data ?? [],
        ));
    }
}
