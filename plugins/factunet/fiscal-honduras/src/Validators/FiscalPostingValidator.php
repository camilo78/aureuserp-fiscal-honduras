<?php

namespace Factunet\FiscalHonduras\Validators;

use Factunet\FiscalHonduras\Enums\DocumentStatus;
use Factunet\FiscalHonduras\Models\FiscalDocument;
use Factunet\FiscalHonduras\Services\FiscalIssuer;
use Factunet\FiscalHonduras\Support\FiscalGuard;
use Webkul\Account\Contracts\PostingValidator;
use Webkul\Account\Enums\PostingError;
use Webkul\Account\Enums\PostingOperation;
use Webkul\Account\Exceptions\PostingException;
use Webkul\Account\Support\Posting\PostingContext;

/**
 * Se engancha al flujo de publicación de AureusERP:
 *  - Publicar: revisa los requisitos fiscales antes de emitir.
 *  - Volver a borrador / cancelar: prohibido si ya hay número fiscal (solo se anula).
 *  - Revertir: prohibido si el documento fiscal está anulado.
 */
class FiscalPostingValidator implements PostingValidator
{
    public function __construct(protected FiscalIssuer $issuer) {}

    public function validate(PostingContext $context): void
    {
        $move = $context->move;

        match ($context->operation) {
            PostingOperation::POST           => $this->validatePost($move),
            PostingOperation::RESET_TO_DRAFT,
            PostingOperation::CANCEL         => $this->validateUndo($move, $context->operation),
            PostingOperation::REVERSE        => $this->validateReverse($move),
        };
    }

    protected function validatePost($move): void
    {
        if (! $this->issuer->appliesTo($move)) {
            return;
        }

        $problems = $this->issuer->problems($move);

        if ($problems !== []) {
            $this->refuse(implode(' ', $problems));
        }
    }

    protected function validateUndo($move, PostingOperation $operation): void
    {
        $document = FiscalDocument::withoutGlobalScopes()->where('move_id', $move->id)->first();

        if (! $document) {
            return;
        }

        if (FiscalGuard::isVoiding() && $document->status === DocumentStatus::EMITIDO) {
            return;
        }

        if ($document->status === DocumentStatus::ANULADO) {
            $this->refuse("El documento fiscal {$document->number} está anulado: no se puede reactivar. Registre una nueva factura.");
        }

        $action = $operation === PostingOperation::CANCEL ? 'cancelar' : 'volver a borrador';

        $this->refuse("Este documento ya tiene el número fiscal {$document->number}: no se puede {$action}. Un documento emitido no se modifica; anúlelo o emita una nota de crédito.");
    }

    protected function validateReverse($move): void
    {
        $document = FiscalDocument::withoutGlobalScopes()->where('move_id', $move->id)->first();

        if ($document?->status === DocumentStatus::ANULADO) {
            $this->refuse("El documento fiscal {$document->number} está anulado: no admite notas de crédito.");
        }
    }

    protected function refuse(string $reason): never
    {
        throw new PostingException(PostingError::MOVE_NOT_POSTABLE, ['reason' => $reason], $reason);
    }
}
