<?php

namespace Factunet\FiscalHonduras\Services;

use Factunet\FiscalHonduras\Enums\DocumentStatus;
use Factunet\FiscalHonduras\Exceptions\FiscalException;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Factunet\FiscalHonduras\Support\FiscalGuard;
use Illuminate\Support\Facades\DB;
use Webkul\Account\Enums\MoveState;
use Webkul\Account\Enums\PaymentState;
use Webkul\Account\Facades\Account as AccountFacade;

/**
 * Anulación de un documento fiscal emitido con errores (art. 41).
 *
 * El número no se libera ni se reutiliza: el documento queda con la leyenda
 * ANULADA y se conserva. El asiento contable de AureusERP se cancela para que
 * no afecte cuentas por cobrar ni el ISV.
 */
class FiscalVoider
{
    public function void(FiscalDocument $document, string $reason, ?int $userId = null): FiscalDocument
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5) {
            throw new FiscalException('Indique el motivo de la anulación (al menos 5 caracteres).');
        }

        if ($document->status === DocumentStatus::ANULADO) {
            throw new FiscalException("El documento {$document->number} ya está anulado.");
        }

        $move = $document->move;

        if ($move && in_array($move->payment_state, [PaymentState::PAID, PaymentState::PARTIAL, PaymentState::IN_PAYMENT], true)) {
            throw new FiscalException("El documento {$document->number} tiene pagos registrados: emita una nota de crédito en lugar de anularlo.");
        }

        $hasActiveCredits = FiscalDocument::withoutGlobalScopes()
            ->where('reference_document_id', $document->id)
            ->where('status', DocumentStatus::EMITIDO->value)
            ->exists();

        if ($hasActiveCredits) {
            throw new FiscalException("El documento {$document->number} tiene notas de crédito vigentes: anúlelas primero.");
        }

        return DB::transaction(function () use ($document, $move, $reason, $userId) {
            if ($move && $move->state !== MoveState::CANCEL) {
                FiscalGuard::whileVoiding(function () use ($move) {
                    if ($move->state === MoveState::POSTED) {
                        AccountFacade::resetToDraftMove($move);
                        $move->refresh();
                    }

                    AccountFacade::cancelMove($move);
                });
            }

            $document->forceFill([
                'status'      => DocumentStatus::ANULADO,
                'voided_at'   => now(),
                'voided_by'   => $userId ?? auth()->id(),
                'void_reason' => $reason,
            ])->save();

            $document->log('anulado', ['reason' => $reason], $userId);

            return $document->refresh();
        });
    }
}
