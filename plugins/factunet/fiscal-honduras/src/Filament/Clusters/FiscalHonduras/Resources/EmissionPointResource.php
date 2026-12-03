<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources;

use BackedEnum;
use Factunet\FiscalHonduras\Enums\EmissionPointType;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\EmissionPointResource\Pages\ManageEmissionPoints;
use Factunet\FiscalHonduras\Models\EmissionPoint;
use Factunet\FiscalHonduras\Models\Establishment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;
use Webkul\Account\Enums\JournalType;
use Webkul\Account\Models\Journal;

class EmissionPointResource extends Resource
{
    protected static ?string $model = EmissionPoint::class;

    protected static ?string $cluster = FiscalHonduras::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-computer-desktop';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'punto de emisión';

    protected static ?string $pluralModelLabel = 'Puntos de emisión';

    /** Solo puntos de establecimientos de las empresas visibles para el usuario. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('establishment');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Hidden::make('creator_id')->default(Auth::id()),
            Select::make('establishment_id')
                ->label('Establecimiento')
                ->options(fn () => Establishment::query()->where('is_active', true)->orderBy('code')->get()->pluck('display_name', 'id'))
                ->required()
                ->live(),
            TextInput::make('code')
                ->label('Código SAR del punto')
                ->required()
                ->length(3)
                ->regex('/^\d{3}$/')
                ->placeholder('001')
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('establishment_id', $get('establishment_id'))->whereNull('deleted_at')),
            TextInput::make('name')
                ->label('Nombre')
                ->placeholder('Caja 1')
                ->required()
                ->maxLength(255),
            Select::make('type')
                ->label('Tipo (art. 49)')
                ->options(EmissionPointType::options())
                ->default(EmissionPointType::FIJO->value)
                ->required(),
            Select::make('journal_id')
                ->label('Diario de ventas')
                ->helperText('Las facturas registradas en este diario se numeran con los CAI de este punto. Un diario por punto.')
                ->options(fn () => Journal::query()->where('type', JournalType::SALE)->pluck('name', 'id'))
                ->unique(ignoreRecord: true)
                ->searchable()
                ->required(),
            Toggle::make('is_active')
                ->label('Activo')
                ->default(true)
                ->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_code')->label('Código')->fontFamily('mono'),
                TextColumn::make('name')->label('Nombre')->searchable(),
                TextColumn::make('establishment.name')->label('Establecimiento'),
                TextColumn::make('type')->label('Tipo')->formatStateUsing(fn (EmissionPointType $state) => $state->label()),
                TextColumn::make('journal.name')->label('Diario de ventas'),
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
            'index' => ManageEmissionPoints::route('/'),
        ];
    }
}
