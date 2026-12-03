<?php

namespace Factunet\FiscalHonduras\Filament\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Webkul\Support\Enums\NavigationGroup;

class FiscalHonduras extends Cluster
{
    protected static ?string $slug = 'invoices/fiscal-honduras';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-check';

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return 'Fiscal Honduras (SAR)';
    }

    public static function getClusterBreadcrumb(): string
    {
        return 'Fiscal Honduras';
    }

    public static function getNavigationGroup(): string|\UnitEnum
    {
        return NavigationGroup::Invoice;
    }
}
