<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources;

use BackedEnum;
use Carbon\Carbon;
use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\CaiResource\Pages\ManageCais;
use Factunet\FiscalHonduras\Models\Cai;
use Factunet\FiscalHonduras\Models\EmissionPoint;
use Factunet\FiscalHonduras\Support\FiscalNumber;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class CaiResource extends Resource
{
    protected static ?string $model = Cai::class;

    protected static ?string $cluster = FiscalHonduras::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'CAI';

    protected static ?string $pluralModelLabel = 'CAI y rangos autorizados';

    public static function getNavigationLabel(): string
    {
        return 'CAI y rangos';
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Cai::query()->where('is_active', true)->get()
            ->filter(fn (Cai $cai) => in_array($cai->statusKey(), ['por_renovar', 'vencido', 'agotado'], true))
            ->count();

        return $count ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Cai $record) => $record?->last_number !== null;

        return $schema->columns(2)->components([
            Hidden::make('creator_id')->default(Auth::id()),
            Hidden::make('company_id')->default(fn () => current_company_id()),
            Select::make('emission_point_id')
                ->label('Punto de emisión')
                ->options(fn () => EmissionPoint::query()->whereHas('establishment')->with('establishment')->get()->pluck('display_name', 'id'))
                ->required()
                ->live()
                ->disabled($locked),
            Select::make('document_type')
                ->label('Tipo de documento')
                ->options(collect(DocumentType::supported())->mapWithKeys(fn (DocumentType $t) => [$t->value => "{$t->value} — {$t->label()}"]))
                ->default(DocumentType::FACTURA->value)
                ->required()
                ->live()
                ->disabled($locked),
            TextInput::make('cai')
                ->label('CAI')
                ->required()
                ->maxLength(64)
                ->placeholder('XXXXXX-XXXXXX-XXXXXX-XXXXXX-XXXXXX-XX')
                ->dehydrateStateUsing(fn (?string $state) => mb_strtoupper(trim((string) $state)))
                ->columnSpanFull()
                ->disabled($locked),
            TextInput::make('range_start')
                ->label('Correlativo inicial')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(FiscalNumber::MAX_SEQUENCE)
                ->required()
                ->live(onBlur: true)
                ->helperText(fn (Get $get) => self::previewNumber($get, 'range_start'))
                ->disabled($locked),
            TextInput::make('range_end')
                ->label('Correlativo final')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(FiscalNumber::MAX_SEQUENCE)
                ->gte('range_start')
                ->required()
                ->live(onBlur: true)
                ->helperText(fn (Get $get) => self::previewNumber($get, 'range_end'))
                ->rule(fn (Get $get, ?Cai $record) => function (string $attribute, $value, $fail) use ($get, $record) {
                    $overlap = Cai::query()
                        ->where('emission_point_id', $get('emission_point_id'))
                        ->where('document_type', $get('document_type'))
                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                        ->where('range_start', '<=', (int) $value)
                        ->where('range_end', '>=', (int) $get('range_start'))
                        ->exists();

                    if ($overlap) {
                        $fail('El rango se superpone con otro CAI del mismo punto y tipo de documento.');
                    }
                })
                ->disabled($locked),
            DatePicker::make('authorization_date')
                ->label('Fecha de autorización')
                ->required()
                ->native(false)
                ->displayFormat('d/m/Y')
                ->default(now())
                ->live()
                ->disabled($locked),
            DatePicker::make('deadline_date')
                ->label('Fecha límite de emisión')
                ->required()
                ->native(false)
                ->displayFormat('d/m/Y')
                ->afterOrEqual('authorization_date')
                ->helperText('Art. 62: vigencia máxima de un año.')
                ->rule(fn (Get $get) => function (string $attribute, $value, $fail) use ($get) {
                    if ($get('authorization_date') && Carbon::parse($value)->gt(Carbon::parse($get('authorization_date'))->addYear())) {
                        $fail('La fecha límite no puede superar un año desde la autorización (art. 62).');
                    }
                })
                ->disabled($locked),
            Toggle::make('is_active')
                ->label('Activo')
                ->default(true)
                ->inline(false),
            Textarea::make('notes')
                ->label('Notas')
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }

    protected static function previewNumber(Get $get, string $field): ?string
    {
        $point = $get('emission_point_id') ? EmissionPoint::query()->with('establishment')->find($get('emission_point_id')) : null;
        $sequence = (int) $get($field);

        if (! $point || ! $get('document_type') || $sequence < 1 || $sequence > FiscalNumber::MAX_SEQUENCE) {
            return null;
        }

        return 'Se imprimirá: '.FiscalNumber::format($point->establishment->code, $point->code, $get('document_type'), $sequence);
    }

    public static function table(Table $table): Table
    {
        $statusLabels = [
            'vigente'     => 'Vigente',
            'por_renovar' => 'Por renovar',
            'agotado'     => 'Agotado',
            'vencido'     => 'Vencido',
            'inactivo'    => 'Inactivo',
        ];

        return $table
            ->defaultSort('deadline_date')
            ->modifyQueryUsing(fn ($query) => $query->with('emissionPoint.establishment'))
            ->columns([
                TextColumn::make('emissionPoint.full_code')->label('Punto')->fontFamily('mono'),
                TextColumn::make('document_type')->label('Tipo')->formatStateUsing(fn (DocumentType $state) => "{$state->value} {$state->label()}"),
                TextColumn::make('cai')->label('CAI')->fontFamily('mono')->copyable()->searchable()->limit(24),
                TextColumn::make('range')->label('Rango autorizado')
                    ->state(fn (Cai $record) => number_format($record->range_start, 0, '', '').' – '.number_format($record->range_end, 0, '', '')),
                TextColumn::make('used')->label('Usados')
                    ->state(fn (Cai $record) => "{$record->usedCount()} de {$record->totalCount()} ({$record->usagePercent()} %)"),
                TextColumn::make('next')->label('Siguiente')->fontFamily('mono')
                    ->state(fn (Cai $record) => $record->nextNumber() ? $record->formattedNumber($record->nextNumber()) : '—'),
                TextColumn::make('deadline_date')->label('Fecha límite')->date('d/m/Y')->sortable()
                    ->description(fn (Cai $record) => $record->isExpired() ? 'vencida' : "faltan {$record->daysUntilDeadline()} días"),
                TextColumn::make('status')->label('Estado')->badge()
                    ->state(fn (Cai $record) => $statusLabels[$record->statusKey()])
                    ->color(fn (Cai $record) => match ($record->statusKey()) {
                        'vigente'     => 'success',
                        'por_renovar' => 'warning',
                        default       => 'danger',
                    }),
                IconColumn::make('is_active')->label('Activo')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('document_type')->label('Tipo')->options(DocumentType::options()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (Cai $record) => $record->last_number === null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCais::route('/'),
        ];
    }
}
