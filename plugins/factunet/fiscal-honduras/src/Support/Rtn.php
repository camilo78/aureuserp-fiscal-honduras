<?php

namespace Factunet\FiscalHonduras\Support;

/**
 * Registro Tributario Nacional: 14 dígitos. Se guarda sin guiones y se
 * muestra como NNNN-NNNN-NNNNNN.
 */
final class Rtn
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);

        return $digits === '' ? null : $digits;
    }

    public static function isValid(?string $value): bool
    {
        $digits = self::normalize($value);

        return $digits !== null && preg_match('/^\d{14}$/', $digits) === 1 && $digits !== str_repeat('0', 14);
    }

    public static function format(?string $value): ?string
    {
        $digits = self::normalize($value);

        if ($digits === null || strlen($digits) !== 14) {
            return $value;
        }

        return substr($digits, 0, 4).'-'.substr($digits, 4, 4).'-'.substr($digits, 8);
    }
}
