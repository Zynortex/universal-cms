<?php

namespace Modules\Content\Filament\Resources\Entries\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Models\Entry;

class EditEntry extends EditRecord
{
    protected static string $resource = EntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label(__('content::content.entries.view'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (Entry $record) => $record->url(), shouldOpenInNewTab: true)
                ->visible(fn (Entry $record) => $record->isPublished()),
            DeleteAction::make(),
        ];
    }
}
