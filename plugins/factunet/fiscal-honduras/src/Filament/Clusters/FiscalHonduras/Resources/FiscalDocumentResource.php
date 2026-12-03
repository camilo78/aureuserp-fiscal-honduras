<?php

namespace Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources;

use BackedEnum;
use Factunet\FiscalHonduras\Enums\DocumentStatus;
use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras;
use Factunet\FiscalHonduras\Filament\Clusters\FiscalHonduras\Resources\FiscalDocumentResource\Pages\ListFiscalDocuments;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Factunet\FiscalHonduras\Services\FiscalVoider;
use Factunet\FiscalHonduras\Support\Rtn;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class FiscalDocumentResource extends Resource
{
    protected static ?string $model = FiscalDocument::class;

    protected static ?string $cluster = FiscalHonduras::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 0;

    protected static ?string $modelLabel = 'documento fiscal';

    protected static ?string $pluralModelLabel = 'Documentos emitidos';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Documento')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('number')->label('Número')->fontFamily('mono')->weight('bold'),
                TextEntry::make('document_type')->label('Tipo')->formatStateUsing(fn (DocumentType $state) => $state->label()),
                TextEntry::make('issue_date')->label('Fecha de emisión')->date('d/m/Y'),
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (DocumentStatus $state) => $state->label())
                    ->color(fn (DocumentStatus $state) => $state->color()),
                TextEntry::make('cai')->label('CAI')->fontFamily('mono')->columnSpanFull(),
                TextEntry::make('range_from')->label('Rango autorizado')
                    ->formatStateUsing(fn (FiscalDocument $record) => "{$record->range_from} al {$record->range_to}")->fontFamily('mono'),
                TextEntry::make('cai_deadline_date')->label('Fecha límite de emisión')->date('d/m/Y'),
                TextEntry::make('customer_name')->label('Cliente'),
                TextEntry::make('customer_rtn')->label('RTN cliente')->formatStateUsing(fn ($state) => Rtn::format($state))->placeholder('—'),
                TextEntry::make('reference_number')->label('Documento que ajusta')->placeholder('—'),
                TextEntry::make('reason')->label('Motivo')->placeholder('—'),
                TextEntry::make('void_reason')->label('Motivo de anulación')->visible(fn (FiscalDocument $record) => $record->isVoided()),
            ]),
            Section::make('Totales')->columnSpan(1)->schema([
                TextEntry::make('subtotal_exempt')->label('Exento')->money('HNL'),
                TextEntry::make('subtotal_exonerated')->label('Exonerado')->money('HNL'),
                TextEntry::make('subtotal_zero_rate')->label('Tasa cero')->money('HNL'),
                TextEntry::make('subtotal_taxed_15')->label('Gravado 15 %')->money('HNL'),
                TextEntry::make('subtotal_taxed_18')->label('Gravado 18 %')->money('HNL'),
                TextEntry::make('isv_15')->label('ISV 15 %')->money('HNL'),
                TextEntry::make('isv_18')->label('ISV 18 %')->money('HNL'),
                TextEntry::make('total')->label('Total')->money('HNL')->weight('bold'),
                TextEntry::make('total_in_words')->label('En letras'),
            ]),
            Section::make('Bitácora')->columnSpanFull()->schema([
                RepeatableEntry::make('logs')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i'),
                    TextEntry::make('action')->label('Acción'),
                    TextEntry::make('user.name')->label('Usuario')->placeholder('Sistema'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Número')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('document_type')->label('Tipo')->formatStateUsing(fn (DocumentType $state) => $state->label()),
                TextColumn::make('issue_date')->label('Fecha')->date('d/m/Y')->sortable(),
                TextColumn::make('customer_name')->label('Cliente')->searchable()->limit(30),
                TextColumn::make('customer_rtn')->label('RTN')->formatStateUsing(fn ($state) => Rtn::format($state))->toggleable(),
                TextColumn::make('total')->label('Total')->money('HNL')->alignEnd()->sortable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (DocumentStatus $state) => $state->label())
                    ->color(fn (DocumentStatus $state) => $state->color()),
                TextColumn::make('cai')->label('CAI')->fontFamily('mono')->limit(14)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('document_type')->label('Tipo')
                    ->options(collect(DocumentType::supported())->mapWithKeys(fn (DocumentType $t) => [$t->value => $t->label()])),
                SelectFilter::make('status')->label('Estado')
                    ->options(collect(DocumentStatus::cases())->mapWithKeys(fn (DocumentStatus $s) => [$s->value => $s->label()])),
                Filter::make('issue_date')
                    ->schema([
                        DatePicker::make('from')->label('Desde'),
                        DatePicker::make('until')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('issue_date', '>=', $date))
                        ->when($data['until'] ?? null, fn ($q, $date) => $q->whereDate('issue_date', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('pdf')
                    ->label('Imprimir')
                    ->icon('heroicon-o-printer')
                    ->url(fn (FiscalDocument $record) => route('fiscal-honduras.documents.pdf', $record->id))
                    ->openUrlInNewTab(),
                Action::make('void')
                    ->label('Anular')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (FiscalDocument $record) => ! $record->isVoided())
                    ->requiresConfirmation()
                    ->modalDescription('El documento queda con la leyenda ANULADA y se conserva (art. 41). El número no se reutiliza. Si ya se cobró, emita una nota de crédito.')
                    ->schema([
                        Textarea::make('reason')->label('Motivo de la anulación')->required()->minLength(5),
                    ])
                    ->action(function (FiscalDocument $record, array $data) {
                        try {
                            app(FiscalVoider::class)->void($record, $data['reason']);

                            Notification::make()->success()->title("Documento {$record->number} anulado")->send();
                        } catch (Throwable $e) {
                            Notification::make()->danger()->title('No se pudo anular')->body($e->getMessage())->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFiscalDocuments::route('/'),
        ];
    }
}
