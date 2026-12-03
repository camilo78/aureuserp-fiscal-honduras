<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\CaiResource\Pages;

use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\CaiResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCais extends ManageRecords
{
    protected static string $resource = CaiResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->icon('heroicon-o-plus-circle'),
        ];
    }
}
