<?php

namespace Factunet\FiscalHonduras\Support;

use Factunet\FiscalHonduras\Enums\DocumentType;
use InvalidArgumentException;

/**
 * Número correlativo de 16 dígitos NNN-NNN-NN-NNNNNNNN (art. 10 numeral 7):
 * establecimiento, punto de emisión, tipo de documento y correlativo de ocho
 * dígitos que inicia en 00000001.
 */
final class FiscalNumber
{
    public const MAX_SEQUENCE = 99_999_999;

    public static function format(string $establishment, string $emissionPoint, DocumentType|string $type, int $sequence): string
    {
        $type = $type instanceof DocumentType ? $type->value : $type;

        if ($sequence < 1 || $sequence > self::MAX_SEQUENCE) {
            throw new InvalidArgumentException("El correlativo {$sequence} está fuera de 1–99999999.");
        }

        foreach (['establecimiento' => $establishment, 'punto de emisión' => $emissionPoint] as $label => $code) {
            if (! preg_match('/^\d{3}$/', $code)) {
                throw new InvalidArgumentException("El código de {$label} debe tener 3 dígitos.");
            }
        }

        if (! preg_match('/^\d{2}$/', $type)) {
            throw new InvalidArgumentException('El tipo de documento debe tener 2 dígitos.');
        }

        return sprintf('%s-%s-%s-%08d', $establishment, $emissionPoint, $type, $sequence);
    }

    /** @return array{establishment: string, emission_point: string, type: string, sequence: int}|null */
    public static function parse(string $number): ?array
    {
        if (! preg_match('/^(\d{3})-(\d{3})-(\d{2})-(\d{8})$/', $number, $m)) {
            return null;
        }

        return [
            'establishment'  => $m[1],
            'emission_point' => $m[2],
            'type'           => $m[3],
            'sequence'       => (int) $m[4],
        ];
    }
}
