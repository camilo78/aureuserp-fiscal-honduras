<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\EstablishmentResource\Pages;

use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\EstablishmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEstablishments extends ManageRecords
{
    protected static string $resource = EstablishmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->icon('heroicon-o-plus-circle'),
        ];
    }
}
