<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Modules\Content\Filament\Resources\ContentTypes\ContentTypeResource;
use Modules\Content\Models\ContentType;

class EditContentType extends EditRecord
{
    use ChecksSchema;

    protected static string $resource = ContentTypeResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['fields'] = array_values(array_filter($data['fields'] ?? [], fn (array $field) => empty($field['removed'])));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->checkSchema(['key' => $this->getRecord()->key] + $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label(__('content::content.types.open'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (ContentType $record) => $record->url(), shouldOpenInNewTab: true)
                ->visible(fn (ContentType $record) => $record->has_archive),
            DeleteAction::make()
                ->before(function (DeleteAction $action, ContentType $record): void {
                    if ($count = $record->entries()->count()) {
                        Notification::make()->danger()->title(__('content::content.types.has_entries', ['count' => $count]))->send();
                        $action->halt();
                    }
                }),
        ];
    }
}
