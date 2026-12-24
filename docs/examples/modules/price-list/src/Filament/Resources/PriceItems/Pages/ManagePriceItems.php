<?php

namespace Modules\PriceList\Filament\Resources\PriceItems\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\PriceList\Filament\Resources\PriceItems\PriceItemResource;

class ManagePriceItems extends ManageRecords
{
    protected static string $resource = PriceItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
