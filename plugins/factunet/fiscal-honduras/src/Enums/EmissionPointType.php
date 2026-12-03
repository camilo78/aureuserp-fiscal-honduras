<?php

namespace Factunet\FiscalHonduras\Enums;

/** Art. 49: los puntos de emisión pueden ser fijos o móviles (venta itinerante). */
enum EmissionPointType: string
{
    case FIJO = 'fijo';
    case MOVIL = 'movil';

    public function label(): string
    {
        return match ($this) {
            self::FIJO  => 'Fijo',
            self::MOVIL => 'Móvil (venta itinerante)',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
