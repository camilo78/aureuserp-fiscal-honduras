<?php

namespace Factunet\FiscalHonduras\Livewire;

use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Enums\IdentificationType;
use Factunet\FiscalHonduras\Exceptions\FiscalException;
use Factunet\FiscalHonduras\Models\EmissionPoint;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Factunet\FiscalHonduras\Models\MoveFiscalDetail;
use Factunet\FiscalHonduras\Services\CaiAllocator;
use Factunet\FiscalHonduras\Services\FiscalIssuer;
use Factunet\FiscalHonduras\Services\FiscalVoider;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;
use Webkul\Account\Enums\MoveState;
use Webkul\Account\Models\Move;

/**
 * Panel fiscal dentro de la factura o nota de crédito de AureusERP:
 * en borrador permite capturar los datos que exige el SAR y muestra qué falta;
 * emitida muestra número, CAI y permite imprimir o anular.
 */
class InvoiceFiscalPanel extends Component
{
    public ?int $recordId = null;

    /** @var array<string, mixed> */
    public array $detail = [
        'is_final_consumer'     => false,
        'customer_name'         => null,
        'customer_id_type'      => null,
        'customer_id_number'    => null,
        'exempt_purchase_order' => null,
        'exonerated_registry'   => null,
        'sag_registry'          => null,
        'reason'                => null,
    ];

    public string $voidReason = '';

    public function mount(int|string|null $recordId = null): void
    {
        $this->recordId = $recordId ? (int) $recordId : null;

        if ($this->recordId && ($existing = MoveFiscalDetail::query()->where('move_id', $this->recordId)->first())) {
            $this->detail = array_merge($this->detail, [
                'is_final_consumer'     => (bool) $existing->is_final_consumer,
                'customer_name'         => $existing->customer_name,
                'customer_id_type'      => $existing->customer_id_type?->value,
                'customer_id_number'    => $existing->customer_id_number,
                'exempt_purchase_order' => $existing->exempt_purchase_order,
                'exonerated_registry'   => $existing->exonerated_registry,
                'sag_registry'          => $existing->sag_registry,
                'reason'                => $existing->reason,
            ]);
        }
    }

    protected function move(): ?Move
    {
        return $this->recordId ? Move::query()->with(['partner', 'journal', 'currency'])->find($this->recordId) : null;
    }

    public function saveDetail(): void
    {
        $move = $this->move();

        if (! $move || $move->state !== MoveState::DRAFT) {
            return;
        }

        $this->validate([
            'detail.is_final_consumer'     => ['boolean'],
            'detail.customer_name'         => ['nullable', 'string', 'max:255'],
            'detail.customer_id_type'      => ['nullable', Rule::enum(IdentificationType::class)],
            'detail.customer_id_number'    => ['nullable', 'string', 'max:30', 'required_with:detail.customer_id_type'],
            'detail.exempt_purchase_order' => ['nullable', 'string', 'max:60'],
            'detail.exonerated_registry'   => ['nullable', 'string', 'max:60'],
            'detail.sag_registry'          => ['nullable', 'string', 'max:60'],
            'detail.reason'                => ['nullable', 'string', 'max:1000'],
        ], [], [
            'detail.customer_id_number' => 'número de identificación',
        ]);

        MoveFiscalDetail::query()->updateOrCreate(
            ['move_id' => $move->id],
            array_map(fn ($v) => $v === '' ? null : $v, $this->detail),
        );

        Notification::make()->success()->title('Datos fiscales guardados')->send();
    }

    public function void(): void
    {
        $document = $this->document();

        if (! $document) {
            return;
        }

        try {
            app(FiscalVoider::class)->void($document, $this->voidReason);

            $this->voidReason = '';
            $this->dispatch('close-modal', id: 'fiscal-void-modal');

            Notification::make()->success()
                ->title("Documento {$document->number} anulado")
                ->body('El número queda consumido y el documento se conserva con la leyenda ANULADA.')
                ->send();

            $this->redirect(request()->header('Referer') ?: url()->previous(), navigate: false);
        } catch (FiscalException|Throwable $e) {
            Notification::make()->danger()->title('No se pudo anular')->body($e->getMessage())->send();
        }
    }

    protected function document(): ?FiscalDocument
    {
        return $this->recordId
            ? FiscalDocument::withoutGlobalScopes()->with('cai')->where('move_id', $this->recordId)->first()
            : null;
    }

    #[On('refreshInvoiceSummary')]
    public function refreshPanel(): void
    {
        // Vuelve a renderizar cuando AureusERP confirma o recalcula la factura.
    }

    public function render(): View
    {
        $move = $this->move();
        $issuer = app(FiscalIssuer::class);
        $type = $move ? FiscalIssuer::documentTypeFor($move) : null;
        $applies = $move && $issuer->appliesTo($move);
        $document = $applies ? $this->document() : null;

        $point = $applies ? EmissionPoint::forJournal($move->journal_id) : null;
        $cai = ($point && $type) ? app(CaiAllocator::class)->findUsable($point, $type, $issuer->issueDate($move)) : null;

        return view('fiscal-honduras::livewire.invoice-fiscal-panel', [
            'move'           => $move,
            'applies'        => $applies,
            'type'           => $type,
            'document'       => $document,
            'point'          => $point,
            'cai'            => $cai,
            'isDraft'        => $move?->state === MoveState::DRAFT,
            'problems'       => ($applies && ! $document && $move->state === MoveState::DRAFT) ? $issuer->problems($move) : [],
            'isCreditNote'   => $type === DocumentType::NOTA_CREDITO,
            'idTypes'        => IdentificationType::options(),
            'pdfUrl'         => $document ? route('fiscal-honduras.documents.pdf', $document) : null,
        ]);
    }
}
