<?php

namespace Modules\Blog\Filament\Resources\Posts\Pages;

use App\Cms\Filament\HasHistory;
use App\Cms\Filament\TranslatesRecord;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Blog\Filament\Resources\Posts\PostResource;

class EditPost extends EditRecord
{
    use HasHistory, TranslatesRecord;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->historyActions(),
            ...$this->translationActions(),
            DeleteAction::make(),
        ];
    }
}
