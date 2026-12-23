<?php

namespace Modules\Pages\Filament\Resources\Pages\Pages;

use App\Cms\Filament\TranslatesRecord;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Pages\Filament\Resources\Pages\PageResource;

class EditPage extends EditRecord
{
    use TranslatesRecord;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->translationActions(),
            DeleteAction::make(),
        ];
    }
}
