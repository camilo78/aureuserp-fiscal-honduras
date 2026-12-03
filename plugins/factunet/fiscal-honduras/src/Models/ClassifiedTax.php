<?php

namespace Factunet\FiscalHonduras\Models;

use Factunet\FiscalHonduras\Enums\FiscalClass;
use Webkul\Account\Models\Tax;

/** Vista de los impuestos de venta para asignarles su clasificación SAR. */
class ClassifiedTax extends Tax
{
    public function getFillable(): array
    {
        return array_merge(parent::getFillable(), ['fiscal_hn_class']);
    }

    public function getCasts(): array
    {
        return array_merge(parent::getCasts(), ['fiscal_hn_class' => FiscalClass::class]);
    }

    public function getMorphClass(): string
    {
        return Tax::class;
    }
}
