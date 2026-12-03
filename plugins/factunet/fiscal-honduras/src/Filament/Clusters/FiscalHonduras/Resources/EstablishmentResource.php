<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources;

use BackedEnum;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\EstablishmentResource\Pages\ManageEstablishments;
use Factunet\FiscalHonduras\Models\Establishment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

class EstablishmentResource extends Resource
{
    protected static ?string $model = Establishment::class;

    protected static ?string $cluster = FiscalHonduras::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'establecimiento';

    protected static ?string $pluralModelLabel = 'Establecimientos';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Hidden::make('creator_id')->default(Auth::id()),
            TextInput::make('code')
                ->label('Código SAR')
                ->required()
                ->length(3)
                ->regex('/^\d{3}$/')
                ->placeholder('000')
                ->helperText('Tres dígitos asignados por el SAR. Casa matriz = 000.')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('company_id', current_company_id())->whereNull('deleted_at')),
            TextInput::make('name')
                ->label('Nombre')
                ->required()
                ->maxLength(255),
            Textarea::make('address')
                ->label('Dirección del establecimiento')
                ->required()
                ->rows(2)
                ->columnSpanFull(),
            TextInput::make('phone')
                ->label('Teléfono')
                ->tel()
                ->maxLength(30),
            Toggle::make('is_active')
                ->label('Activo')
                ->default(true)
                ->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('Código')->fontFamily('mono')->sortable(),
                TextColumn::make('name')->label('Nombre')->searchable(),
                TextColumn::make('address')->label('Dirección')->limit(60),
                TextColumn::make('emission_points_count')->label('Puntos de emisión')->counts('emissionPoints'),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEstablishments::route('/'),
        ];
    }
}
