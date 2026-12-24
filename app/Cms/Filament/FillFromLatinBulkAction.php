<?php

namespace App\Cms\Filament;

use App\Cms\Content\CyrillicDraft;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\LazyCollection;

/**
 * Черновики на узбекской кириллице для отмеченных записей. Запись, у которой кириллица уже есть, не трогает:
 * там могла поработать рука человека. Поэтому на большом списке действие можно просто повторить.
 */
class FillFromLatinBulkAction extends BulkAction
{
    /** Обычный хостинг прерывает запрос на тридцатой секунде. */
    protected const SECONDS = 15;

    public static function getDefaultName(): ?string
    {
        return 'fillFromLatin';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('languages.fill'))
            ->icon(Heroicon::OutlinedLanguage)
            ->visible(fn () => app(CyrillicDraft::class)->isAvailable())
            ->requiresConfirmation()
            ->modalDescription(__('languages.fill_selected_hint'))
            ->chunkSelectedRecords(100)
            ->deselectRecordsAfterCompletion()
            ->action(function (LazyCollection $records, $livewire): void {
                $drafts = app(CyrillicDraft::class);
                $deadline = microtime(true) + self::SECONDS;
                $count = ['made' => 0, 'ready' => 0, 'no_latin' => 0];
                $isStopped = false;

                foreach ($records as $record) {
                    if ($isStopped = microtime(true) > $deadline) {
                        break;
                    }

                    if ($livewire::getResource()::canEdit($record)) {
                        $count[$record->translation(CyrillicDraft::CYRILLIC) ? 'ready' : ($drafts->make($record) ? 'made' : 'no_latin')]++;
                    }
                }

                Notification::make()
                    ->status($isStopped ? 'warning' : 'success')
                    ->title(__('languages.fill_made', ['count' => $count['made']]))
                    ->body(implode(' ', array_filter([
                        $count['made'] ? __('languages.fill_check') : null,
                        $count['ready'] ? __('languages.fill_ready', ['count' => $count['ready']]) : null,
                        $count['no_latin'] ? __('languages.fill_no_latin', ['count' => $count['no_latin']]) : null,
                        $isStopped ? __('languages.fill_again') : null,
                    ])))
                    ->persistent()
                    ->send();
            });
    }
}
