<?php

namespace Modules\Pages\Filament\Resources\Pages\Pages;

use App\Filament\Concerns\ListsManyRecords;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Pages\Filament\Resources\Pages\PageResource;

class ListPages extends ListRecords
{
    use ListsManyRecords;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
