<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\TaxClassificationResource\Pages;

use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\TaxClassificationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTaxClassifications extends ManageRecords
{
    protected static string $resource = TaxClassificationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->icon('heroicon-o-plus-circle'),
        ];
    }
}
