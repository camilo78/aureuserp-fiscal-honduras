<?php

namespace Factunet\FiscalHonduras\Enums;

/**
 * Clasificación fiscal de un impuesto de venta para discriminar los valores
 * que exige el art. 11 numerales 1.g, 1.h y 1.i del Reglamento: exentos,
 * exonerados, gravados con alícuota cero y gravados por tarifa (15 % y 18 %).
 */
enum FiscalClass: string
{
    case GRAVADO_15 = 'gravado_15';
    case GRAVADO_18 = 'gravado_18';
    case EXENTO = 'exento';
    case EXONERADO = 'exonerado';
    case TASA_CERO = 'tasa_cero';

    public function label(): string
    {
        return match ($this) {
            self::GRAVADO_15 => 'Gravado 15 %',
            self::GRAVADO_18 => 'Gravado 18 %',
            self::EXENTO     => 'Exento',
            self::EXONERADO  => 'Exonerado',
            self::TASA_CERO  => 'Tasa cero (exportación)',
        };
    }

    public function isTaxed(): bool
    {
        return in_array($this, [self::GRAVADO_15, self::GRAVADO_18], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
