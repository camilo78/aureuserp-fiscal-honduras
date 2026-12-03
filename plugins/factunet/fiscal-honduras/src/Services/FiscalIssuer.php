<?php

namespace Factunet\FiscalHonduras\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Factunet\FiscalHonduras\Enums\DocumentStatus;
use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Exceptions\FiscalException;
use Factunet\FiscalHonduras\Models\EmissionPoint;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Factunet\FiscalHonduras\Models\Issuer;
use Factunet\FiscalHonduras\Models\MoveFiscalDetail;
use Factunet\FiscalHonduras\Support\AmountInWords;
use Factunet\FiscalHonduras\Support\Rtn;
use Illuminate\Support\Facades\DB;
use Webkul\Account\Enums\MoveType;
use Webkul\Account\Models\Move;

/**
 * Emite el documento fiscal de una factura o nota de crédito de clientes de
 * AureusERP: valida los requisitos del Reglamento, asigna el correlativo del
 * CAI y guarda una copia inmutable de lo que se imprime.
 */
class FiscalIssuer
{
    public const FINAL_CONSUMER_LEGEND = 'CONSUMIDOR FINAL';

    public function __construct(
        protected CaiAllocator $allocator,
        protected TaxBreakdown $breakdown,
    ) {}

    public static function documentTypeFor(Move $move): ?DocumentType
    {
        return match ($move->move_type) {
            MoveType::OUT_INVOICE => DocumentType::FACTURA,
            MoveType::OUT_REFUND  => DocumentType::NOTA_CREDITO,
            default               => null,
        };
    }

    /** ¿Esta factura debe llevar número fiscal del SAR? */
    public function appliesTo(Move $move): bool
    {
        return static::documentTypeFor($move) !== null && Issuer::isActiveFor($move->company_id);
    }

    public function issueDate(Move $move): CarbonInterface
    {
        return Carbon::parse($move->invoice_date ?? now())->startOfDay();
    }

    /**
     * Revisa que la factura cumpla todo antes de emitir. No reserva número.
     *
     * @return list<string>
     */
    public function problems(Move $move): array
    {
        $type = static::documentTypeFor($move);

        if (! $type) {
            return [];
        }

        $problems = [];
        $issuer = Issuer::forCompany($move->company_id);

        if (! $issuer) {
            return ['Configure los datos del emisor (RTN, razón social, dirección, teléfono y correo) en Fiscal Honduras.'];
        }

        if (! Rtn::isValid($issuer->rtn)) {
            $problems[] = 'El RTN del emisor no es válido: debe tener 14 dígitos.';
        }

        foreach (['legal_name' => 'razón social', 'main_address' => 'dirección de la casa matriz', 'phone' => 'teléfono', 'email' => 'correo electrónico'] as $field => $label) {
            if (blank($issuer->{$field})) {
                $problems[] = "Falta la {$label} del emisor.";
            }
        }

        $point = EmissionPoint::forJournal($move->journal_id);

        if (! $point) {
            $journal = $move->journal?->name ?? 'seleccionado';
            $problems[] = "El diario «{$journal}» no está asociado a un punto de emisión activo. Asócielo en Fiscal Honduras → Puntos de emisión.";
        }

        $date = $this->issueDate($move);

        if ($date->gt(now()->startOfDay())) {
            $problems[] = 'La fecha de la factura no puede ser posterior a hoy: el documento se emite en la fecha de la operación (art. 14).';
        }

        if ($point && ! $this->allocator->findUsable($point, $type, $date)) {
            $problems[] = "No hay un CAI vigente para {$type->label()} en el punto {$point->full_code} a la fecha {$date->format('d/m/Y')}.";
        }

        $breakdown = $this->breakdown->forMove($move);

        if ($breakdown['unclassified'] !== []) {
            $problems[] = 'Clasifique estos impuestos como gravado 15 %, gravado 18 %, exento, exonerado o tasa cero: '.implode(', ', $breakdown['unclassified']).'.';
        }

        if (abs($breakdown['total'] - abs((float) $move->amount_total)) > 0.01) {
            $problems[] = sprintf(
                'El desglose fiscal (L %s) no coincide con el total de la factura (L %s).',
                number_format($breakdown['total'], 2),
                number_format(abs((float) $move->amount_total), 2),
            );
        }

        if ($breakdown['total'] <= 0) {
            $problems[] = 'El documento debe tener un importe mayor que cero.';
        }

        $detail = $this->detailFor($move);

        if ($type === DocumentType::NOTA_CREDITO) {
            return array_merge($problems, $this->creditNoteProblems($move, $detail, $breakdown['total']));
        }

        // Cliente
        $partner = $move->partner;
        $rawRtn = $partner?->tax_id;
        $isFinalConsumer = $this->isFinalConsumer($move, $detail);

        if (! $isFinalConsumer && ! Rtn::isValid($rawRtn)) {
            $problems[] = "El RTN del cliente «{$partner?->name}» no es válido (14 dígitos). Corríjalo o marque la venta como consumidor final.";
        }

        $threshold = (float) $issuer->final_consumer_threshold;
        $totalInLempiras = abs((float) ($move->amount_total_signed ?? $move->amount_total));

        if ($isFinalConsumer && $totalInLempiras > $threshold) {
            $name = $this->customerName($move, $detail, true);

            if ($name === self::FINAL_CONSUMER_LEGEND || blank($name) || blank($detail?->customer_id_type) || blank($detail?->customer_id_number)) {
                $problems[] = sprintf(
                    'La venta a consumidor final supera L %s: indique nombres y apellidos, tipo y número de documento de identificación del cliente (art. 11).',
                    number_format($threshold, 2),
                );
            }
        }

        // Exonerados (art. 11 numeral 4)
        $hasExoneratedLines = $breakdown['subtotal_exonerated'] > 0;
        $hasExonerationData = (bool) $detail?->isExonerated();

        if ($hasExoneratedLines && ! $hasExonerationData) {
            $problems[] = 'Hay líneas exoneradas: registre el número de la Orden de Compra Exenta, la Constancia del Registro de Exonerados o el registro de la SAG.';
        }

        if ($hasExonerationData && ($breakdown['isv_15'] + $breakdown['isv_18']) > 0) {
            $problems[] = 'El cliente está marcado como exonerado pero la factura cobra ISV: use el impuesto «Exonerado» en las líneas.';
        }

        return $problems;
    }

    /** Emite el documento. Debe llamarse dentro de la transacción de publicación. */
    public function issue(Move $move): FiscalDocument
    {
        $existing = FiscalDocument::withoutGlobalScopes()->where('move_id', $move->id)->first();

        if ($existing) {
            return $existing;
        }

        $problems = $this->problems($move);

        if ($problems !== []) {
            throw FiscalException::withProblems($problems);
        }

        return DB::transaction(function () use ($move) {
            $type = static::documentTypeFor($move);
            $issuer = Issuer::forCompany($move->company_id);
            $point = EmissionPoint::forJournal($move->journal_id);
            $date = $this->issueDate($move);
            $detail = $this->detailFor($move);
            $breakdown = $this->breakdown->forMove($move);

            ['cai' => $cai, 'sequence' => $sequence, 'number' => $number] = $this->allocator->allocate($point, $type, $date);

            $customer = $type === DocumentType::NOTA_CREDITO
                ? $this->customerFromOrigin($move)
                : $this->customerSnapshot($move, $detail);

            $currency = $move->currency?->name ?? 'HNL';
            $rate = (float) $move->invoice_currency_rate;

            $document = FiscalDocument::create(array_merge($customer, [
                'company_id'          => $move->company_id,
                'move_id'             => $move->id,
                'cai_id'              => $cai->id,
                'emission_point_id'   => $point->id,
                'document_type'       => $type,
                'establishment_code'  => $point->establishment->code,
                'emission_point_code' => $point->code,
                'sequence'            => $sequence,
                'number'              => $number,
                'status'              => DocumentStatus::EMITIDO,

                'cai'               => $cai->cai,
                'cai_deadline_date' => $cai->deadline_date,
                'range_from'        => $cai->rangeFrom(),
                'range_to'          => $cai->rangeTo(),

                'issuer_rtn'            => Rtn::normalize($issuer->rtn),
                'issuer_legal_name'     => $issuer->legal_name,
                'issuer_trade_name'     => $issuer->trade_name,
                'issuer_main_address'   => $issuer->main_address,
                'issuer_branch_address' => $point->establishment->address,
                'issuer_phone'          => $point->establishment->phone ?: $issuer->phone,
                'issuer_email'          => $issuer->email,

                'exempt_purchase_order' => $detail?->exempt_purchase_order,
                'exonerated_registry'   => $detail?->exonerated_registry,
                'sag_registry'          => $detail?->sag_registry,

                'currency_code' => $currency,
                'exchange_rate' => $currency !== 'HNL' && $rate > 0 ? round(1 / $rate, 6) : null,

                'subtotal_exempt'     => $breakdown['subtotal_exempt'],
                'subtotal_exonerated' => $breakdown['subtotal_exonerated'],
                'subtotal_zero_rate'  => $breakdown['subtotal_zero_rate'],
                'subtotal_taxed_15'   => $breakdown['subtotal_taxed_15'],
                'subtotal_taxed_18'   => $breakdown['subtotal_taxed_18'],
                'isv_15'              => $breakdown['isv_15'],
                'isv_18'              => $breakdown['isv_18'],
                'discount_total'      => $breakdown['discount_total'],
                'total'               => $breakdown['total'],
                'total_in_words'      => AmountInWords::lempiras($breakdown['total'], $this->currencyWords($currency)),
                'lines'               => $breakdown['lines'],

                'issue_date' => $date,
                'issued_at'  => now(),
                'issued_by'  => auth()->id(),
            ]));

            $document->log('emitido', [
                'number' => $number,
                'cai'    => $cai->cai,
                'move'   => $move->name,
                'total'  => $breakdown['total'],
            ]);

            return $document;
        });
    }

    public function detailFor(Move $move): ?MoveFiscalDetail
    {
        return MoveFiscalDetail::query()->where('move_id', $move->id)->first();
    }

    public function isFinalConsumer(Move $move, ?MoveFiscalDetail $detail = null): bool
    {
        $detail ??= $this->detailFor($move);

        return (bool) $detail?->is_final_consumer || blank(Rtn::normalize($move->partner?->tax_id));
    }

    protected function customerName(Move $move, ?MoveFiscalDetail $detail, bool $isFinalConsumer): string
    {
        $name = trim((string) ($detail?->customer_name ?: $move->partner?->name));

        if ($isFinalConsumer && ($name === '' || mb_strtoupper($name) === self::FINAL_CONSUMER_LEGEND)) {
            return self::FINAL_CONSUMER_LEGEND;
        }

        return $name;
    }

    protected function customerSnapshot(Move $move, ?MoveFiscalDetail $detail): array
    {
        $isFinalConsumer = $this->isFinalConsumer($move, $detail);
        $partner = $move->partner;

        return [
            'partner_id'         => $partner?->id,
            'is_final_consumer'  => $isFinalConsumer,
            'customer_name'      => $this->customerName($move, $detail, $isFinalConsumer),
            'customer_rtn'       => $isFinalConsumer ? null : Rtn::normalize($partner?->tax_id),
            'customer_id_type'   => $detail?->customer_id_type?->value,
            'customer_id_number' => $detail?->customer_id_number,
            'customer_address'   => $partner ? trim(implode(', ', array_filter([$partner->street1, $partner->street2, $partner->city]))) ?: null : null,
        ];
    }

    /** La nota de crédito identifica al mismo adquirente y al comprobante que ajusta (art. 26). */
    protected function customerFromOrigin(Move $move): array
    {
        $origin = $this->originDocument($move);
        $detail = $this->detailFor($move);

        return [
            'partner_id'            => $origin->partner_id,
            'is_final_consumer'     => $origin->is_final_consumer,
            'customer_name'         => $origin->customer_name,
            'customer_rtn'          => $origin->customer_rtn,
            'customer_id_type'      => $origin->customer_id_type,
            'customer_id_number'    => $origin->customer_id_number,
            'customer_address'      => $origin->customer_address,
            'reference_document_id' => $origin->id,
            'reference_cai'         => $origin->cai,
            'reference_number'      => $origin->number,
            'reference_date'        => $origin->issue_date,
            'reason'                => $this->creditNoteReason($move, $detail),
        ];
    }

    public function originDocument(Move $move): ?FiscalDocument
    {
        if (! $move->reversed_entry_id) {
            return null;
        }

        return FiscalDocument::withoutGlobalScopes()->where('move_id', $move->reversed_entry_id)->first();
    }

    protected function creditNoteReason(Move $move, ?MoveFiscalDetail $detail): ?string
    {
        return trim((string) ($detail?->reason ?: $move->reference)) ?: null;
    }

    /** @return list<string> */
    protected function creditNoteProblems(Move $move, ?MoveFiscalDetail $detail, float $total): array
    {
        $problems = [];
        $origin = $this->originDocument($move);

        if (! $origin) {
            return ['La nota de crédito debe originarse de una factura con número fiscal: use «Revertir» sobre la factura emitida (art. 26).'];
        }

        if ($origin->status === DocumentStatus::ANULADO) {
            $problems[] = "La factura {$origin->number} está anulada: no admite notas de crédito.";
        }

        if (! $this->creditNoteReason($move, $detail)) {
            $problems[] = 'Indique el motivo de la nota de crédito (art. 26).';
        }

        $alreadyCredited = (float) FiscalDocument::withoutGlobalScopes()
            ->where('reference_document_id', $origin->id)
            ->where('document_type', DocumentType::NOTA_CREDITO->value)
            ->where('status', DocumentStatus::EMITIDO->value)
            ->sum('total');

        if ($alreadyCredited + $total - (float) $origin->total > 0.01) {
            $problems[] = sprintf(
                'Las notas de crédito (L %s) superarían el total de la factura %s (L %s).',
                number_format($alreadyCredited + $total, 2),
                $origin->number,
                number_format((float) $origin->total, 2),
            );
        }

        return $problems;
    }

    protected function currencyWords(string $currency): string
    {
        return match ($currency) {
            'HNL'   => 'LEMPIRAS',
            'USD'   => 'DÓLARES',
            'EUR'   => 'EUROS',
            default => $currency,
        };
    }
}
