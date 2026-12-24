<?php

namespace Modules\Blog\Filament\Resources\Posts\Pages;

use App\Filament\Concerns\ListsManyRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Blog\Filament\Resources\Posts\PostResource;

class ListPosts extends ListRecords
{
    use ListsManyRecords;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
