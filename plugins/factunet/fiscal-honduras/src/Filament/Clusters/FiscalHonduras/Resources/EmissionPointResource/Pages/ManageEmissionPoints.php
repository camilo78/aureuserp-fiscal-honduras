<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\EmissionPointResource\Pages;

use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\EmissionPointResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEmissionPoints extends ManageRecords
{
    protected static string $resource = EmissionPointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->icon('heroicon-o-plus-circle'),
        ];
    }
}
