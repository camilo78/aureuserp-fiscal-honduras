<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources;

use BackedEnum;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\IssuerResource\Pages\ManageIssuers;
use Factunet\FiscalHonduras\Models\Issuer;
use Factunet\FiscalHonduras\Support\Rtn;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Webkul\Support\Models\Company;

class IssuerResource extends Resource
{
    protected static ?string $model = Issuer::class;

    protected static ?string $cluster = FiscalHonduras::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'emisor';

    protected static ?string $pluralModelLabel = 'Datos del emisor';

    public static function getNavigationLabel(): string
    {
        return 'Datos del emisor';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('creator_id')->default(Auth::id()),
            Section::make('Empresa')
                ->columns(2)
                ->schema([
                    Select::make('company_id')
                        ->label('Empresa')
                        ->options(fn () => Company::query()->pluck('name', 'id'))
                        ->default(fn () => current_company_id())
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->searchable(),
                    Toggle::make('is_active')
                        ->label('Exigir facturación SAR')
                        ->helperText('Activo: toda factura y nota de crédito de clientes de la empresa se emite con CAI y número fiscal.')
                        ->inline(false),
                ]),
            Section::make('Datos impresos en el documento (art. 10)')
                ->columns(2)
                ->schema([
                    TextInput::make('rtn')
                        ->label('RTN')
                        ->required()
                        ->mask('9999-9999-999999')
                        ->placeholder('0801-1990-123456')
                        ->dehydrateStateUsing(fn (?string $state) => Rtn::normalize($state))
                        ->formatStateUsing(fn (?string $state) => Rtn::format($state))
                        ->rule(fn () => function (string $attribute, $value, $fail) {
                            if (! Rtn::isValid($value)) {
                                $fail('El RTN debe tener 14 dígitos.');
                            }
                        }),
                    TextInput::make('legal_name')
                        ->label('Nombres y apellidos o razón social')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('trade_name')
                        ->label('Nombre comercial')
                        ->maxLength(255),
                    TextInput::make('phone')
                        ->label('Teléfono')
                        ->tel()
                        ->required()
                        ->maxLength(30),
                    TextInput::make('email')
                        ->label('Correo del contrato de adhesión')
                        ->email()
                        ->required(),
                    TextInput::make('final_consumer_threshold')
                        ->label('Identificar al consumidor final a partir de')
                        ->numeric()
                        ->prefix('L')
                        ->default(10000)
                        ->required()
                        ->helperText('Art. 11: L 10,000.00 salvo que SEFIN lo modifique por acuerdo.'),
                    Textarea::make('main_address')
                        ->label('Dirección de la casa matriz')
                        ->required()
                        ->rows(2)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company.name')->label('Empresa'),
                TextColumn::make('legal_name')->label('Razón social')->searchable(),
                TextColumn::make('rtn')->label('RTN')->formatStateUsing(fn ($state) => Rtn::format($state))->fontFamily('mono'),
                TextColumn::make('trade_name')->label('Nombre comercial'),
                IconColumn::make('is_active')->label('SAR activo')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageIssuers::route('/'),
        ];
    }
}
