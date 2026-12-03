<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\IssuerResource\Pages;

use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\IssuerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageIssuers extends ManageRecords
{
    protected static string $resource = IssuerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->icon('heroicon-o-plus-circle'),
        ];
    }
}
