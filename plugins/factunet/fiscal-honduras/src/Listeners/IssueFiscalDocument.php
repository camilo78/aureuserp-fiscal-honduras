<?php

namespace Factunet\FiscalHonduras\Listeners;

use Factunet\FiscalHonduras\Services\FiscalIssuer;
use Webkul\Account\Events\MoveConfirmed;

/**
 * Asigna el número fiscal cuando AureusERP confirma una factura o nota de
 * crédito. Corre de forma síncrona dentro de la transacción de publicación:
 * si falla, la factura vuelve a borrador y el correlativo no se consume.
 */
class IssueFiscalDocument
{
    public function __construct(protected FiscalIssuer $issuer) {}

    public function handle(MoveConfirmed $event): void
    {
        if ($this->issuer->appliesTo($event->move)) {
            $this->issuer->issue($event->move);
        }
    }
}
