<?php

namespace Factunet\FiscalHonduras\Services;

use Factunet\FiscalHonduras\Enums\FiscalClass;
use Webkul\Account\Enums\DisplayType;
use Webkul\Account\Models\Move;
use Webkul\Account\Models\MoveLine;
use Webkul\Account\Models\Tax;

/**
 * Discrimina los valores de una factura como exige el art. 11:
 * exentos, exonerados, tasa cero, subtotales gravados por tarifa e ISV por
 * tarifa. Trabaja en la moneda de la factura.
 */
class TaxBreakdown
{
    /**
     * @return array{
     *   subtotal_exempt: float, subtotal_exonerated: float, subtotal_zero_rate: float,
     *   subtotal_taxed_15: float, subtotal_taxed_18: float, isv_15: float, isv_18: float,
     *   discount_total: float, total: float, lines: list<array<string, mixed>>, unclassified: list<string>
     * }
     */
    public function forMove(Move $move): array
    {
        $result = [
            'subtotal_exempt'     => 0.0,
            'subtotal_exonerated' => 0.0,
            'subtotal_zero_rate'  => 0.0,
            'subtotal_taxed_15'   => 0.0,
            'subtotal_taxed_18'   => 0.0,
            'isv_15'              => 0.0,
            'isv_18'              => 0.0,
            'discount_total'      => 0.0,
            'total'               => 0.0,
            'lines'               => [],
            'unclassified'        => [],
        ];

        $move->loadMissing(['lines.taxes', 'lines.product', 'lines.uom']);

        $productLines = $move->lines->filter(fn (MoveLine $l) => $l->display_type === DisplayType::PRODUCT);

        foreach ($productLines as $line) {
            $base = round(abs((float) $line->price_subtotal), 2);
            $gross = round(abs((float) $line->quantity * (float) $line->price_unit), 2);
            $discount = round(max(0, $gross - $base), 2);

            $class = $this->classify($line, $result['unclassified']);

            $key = match ($class) {
                FiscalClass::GRAVADO_15 => 'subtotal_taxed_15',
                FiscalClass::GRAVADO_18 => 'subtotal_taxed_18',
                FiscalClass::EXONERADO  => 'subtotal_exonerated',
                FiscalClass::TASA_CERO  => 'subtotal_zero_rate',
                FiscalClass::EXENTO     => 'subtotal_exempt',
            };

            $result[$key] += $base;
            $result['discount_total'] += $discount;

            $result['lines'][] = [
                'description'  => (string) ($line->name ?: $line->product?->name),
                'quantity'     => (float) $line->quantity,
                'uom'          => $line->uom?->name,
                'unit_price'   => round((float) $line->price_unit, 2),
                'discount'     => $discount,
                'subtotal'     => $base,
                'fiscal_class' => $class->value,
            ];
        }

        // El ISV se toma de las líneas de impuesto ya calculadas por AureusERP,
        // para que el documento fiscal coincida exactamente con la contabilidad.
        $taxLines = $move->lines->filter(fn (MoveLine $l) => $l->display_type === DisplayType::TAX);

        foreach ($taxLines as $taxLine) {
            $tax = $taxLine->tax_line_id ? Tax::withoutGlobalScopes()->find($taxLine->tax_line_id) : null;
            $class = $this->taxClass($tax);
            $amount = round(abs((float) $taxLine->amount_currency), 2);

            if ($class === FiscalClass::GRAVADO_18) {
                $result['isv_18'] += $amount;
            } elseif ($class === FiscalClass::GRAVADO_15) {
                $result['isv_15'] += $amount;
            } elseif ($amount > 0) {
                $result['unclassified'][] = $tax?->name ?? 'impuesto sin nombre';
            }
        }

        foreach ($result as $key => $value) {
            if (is_float($value)) {
                $result[$key] = round($value, 2);
            }
        }

        $result['total'] = round(
            $result['subtotal_exempt'] + $result['subtotal_exonerated'] + $result['subtotal_zero_rate']
            + $result['subtotal_taxed_15'] + $result['subtotal_taxed_18']
            + $result['isv_15'] + $result['isv_18'],
            2
        );

        $result['unclassified'] = array_values(array_unique($result['unclassified']));

        return $result;
    }

    /** @param  list<string>  $unclassified */
    protected function classify(MoveLine $line, array &$unclassified): FiscalClass
    {
        $taxes = $line->taxes;

        if ($taxes->isEmpty()) {
            return FiscalClass::EXENTO;
        }

        $classes = $taxes->map(function (Tax $tax) use (&$unclassified) {
            $class = $this->taxClass($tax);

            if ($class === null) {
                $unclassified[] = $tax->name;
            }

            return $class;
        })->filter();

        // Si la línea lleva un impuesto gravado, manda la tarifa más alta.
        foreach ([FiscalClass::GRAVADO_18, FiscalClass::GRAVADO_15, FiscalClass::TASA_CERO, FiscalClass::EXONERADO] as $priority) {
            if ($classes->contains($priority)) {
                return $priority;
            }
        }

        return FiscalClass::EXENTO;
    }

    protected function taxClass(?Tax $tax): ?FiscalClass
    {
        if (! $tax) {
            return null;
        }

        $value = $tax->getAttribute('fiscal_hn_class');

        if ($value) {
            return FiscalClass::tryFrom($value);
        }

        // Sin clasificación explícita: se deduce por la tasa si es inequívoca.
        return match (round((float) $tax->amount, 2)) {
            15.0    => FiscalClass::GRAVADO_15,
            18.0    => FiscalClass::GRAVADO_18,
            default => null,
        };
    }
}
