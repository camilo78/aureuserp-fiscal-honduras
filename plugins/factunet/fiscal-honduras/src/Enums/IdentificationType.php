<?php

namespace Factunet\FiscalHonduras\Enums;

/**
 * Documento de identificación del consumidor final cuando la venta excede
 * L 10,000.00 (art. 11, penúltimo párrafo del numeral 2).
 */
enum IdentificationType: string
{
    case IDENTIDAD = 'identidad';
    case PASAPORTE = 'pasaporte';
    case CARNE_RESIDENTE = 'carne_residente';
    case RTN = 'rtn';

    public function label(): string
    {
        return match ($this) {
            self::IDENTIDAD       => 'Tarjeta de identidad',
            self::PASAPORTE       => 'Pasaporte',
            self::CARNE_RESIDENTE => 'Carné de residente',
            self::RTN             => 'RTN',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
