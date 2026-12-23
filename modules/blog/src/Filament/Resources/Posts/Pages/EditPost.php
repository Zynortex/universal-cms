<?php

namespace Modules\Blog\Filament\Resources\Posts\Pages;

use App\Cms\Filament\TranslatesRecord;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Blog\Filament\Resources\Posts\PostResource;

class EditPost extends EditRecord
{
    use TranslatesRecord;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->translationActions(),
            DeleteAction::make(),
        ];
    }
}
