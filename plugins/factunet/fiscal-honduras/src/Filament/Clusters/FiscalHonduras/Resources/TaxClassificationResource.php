<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources;

use BackedEnum;
use Factunet\FiscalHonduras\Enums\FiscalClass;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\TaxClassificationResource\Pages\ManageTaxClassifications;
use Factunet\FiscalHonduras\Models\ClassifiedTax;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Webkul\Account\Enums\TypeTaxUse;

class TaxClassificationResource extends Resource
{
    protected static ?string $model = ClassifiedTax::class;

    protected static ?string $cluster = FiscalHonduras::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'impuesto';

    protected static ?string $pluralModelLabel = 'Clasificación de impuestos';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type_tax_use', TypeTaxUse::SALE);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('fiscal_hn_class')
                ->label('Clasificación SAR')
                ->options(FiscalClass::options())
                ->helperText('Determina en qué renglón de la factura se discrimina el valor (art. 11).')
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Impuesto')->searchable(),
                TextColumn::make('amount')->label('Tasa')->suffix(' %')->numeric(2),
                TextColumn::make('fiscal_hn_class')->label('Clasificación SAR')->badge()
                    ->formatStateUsing(fn (?FiscalClass $state) => $state?->label() ?? 'Sin clasificar')
                    ->color(fn (?FiscalClass $state) => $state ? 'success' : 'warning')
                    ->placeholder('Sin clasificar'),
            ])
            ->recordActions([EditAction::make()->label('Clasificar')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTaxClassifications::route('/'),
        ];
    }
}
