<?php

namespace Factunet\FiscalHonduras\Support;

use InvalidArgumentException;

/**
 * Importe total en letras (art. 11 numeral 1.k), en español de Honduras:
 * 13225.50 → "TRECE MIL DOSCIENTOS VEINTICINCO LEMPIRAS CON 50/100".
 */
final class AmountInWords
{
    private const UNITS = [
        '', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE',
    ];

    private const TENS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    private const HUNDREDS = [
        '', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS',
    ];

    public static function lempiras(float|string $amount, string $currencyName = 'LEMPIRAS'): string
    {
        $amount = round(abs((float) $amount), 2);

        if ($amount >= 1_000_000_000_000) {
            throw new InvalidArgumentException('Importe demasiado grande para expresarlo en letras.');
        }

        $integer = (int) floor($amount);
        $cents = (int) round(($amount - $integer) * 100);

        if ($cents === 100) {
            $integer++;
            $cents = 0;
        }

        $words = $integer === 0 ? 'CERO' : self::integerToWords($integer, true);

        if ($integer === 1) {
            $currencyName = match ($currencyName) {
                'LEMPIRAS' => 'LEMPIRA',
                'DÓLARES'  => 'DÓLAR',
                'EUROS'    => 'EURO',
                default    => $currencyName,
            };
        }

        // "UN MILLÓN DE LEMPIRAS", "DOS MILLONES DE LEMPIRAS"
        if ($integer >= 1_000_000 && $integer % 1_000_000 === 0) {
            $currencyName = 'DE '.$currencyName;
        }

        return sprintf('%s %s CON %02d/100', $words, $currencyName, $cents);
    }

    /** Convierte un entero; $apocopate cambia "UNO" final por "UN" (UN LEMPIRA, VEINTIÚN MIL). */
    public static function integerToWords(int $number, bool $apocopate = false): string
    {
        if ($number === 0) {
            return 'CERO';
        }

        $parts = [];

        $millions = intdiv($number, 1_000_000);
        $thousands = intdiv($number % 1_000_000, 1000);
        $rest = $number % 1000;

        if ($millions > 0) {
            $parts[] = $millions === 1
                ? 'UN MILLÓN'
                : self::belowThousand($millions, true).' MILLONES';
        }

        if ($thousands > 0) {
            $parts[] = $thousands === 1 ? 'MIL' : self::belowThousand($thousands, true).' MIL';
        }

        if ($rest > 0) {
            $parts[] = self::belowThousand($rest, $apocopate);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $number, bool $apocopate): string
    {
        if ($number === 100) {
            return 'CIEN';
        }

        $hundreds = intdiv($number, 100);
        $rest = $number % 100;

        $words = [];

        if ($hundreds > 0) {
            $words[] = self::HUNDREDS[$hundreds];
        }

        if ($rest > 0) {
            $words[] = self::belowHundred($rest, $apocopate);
        }

        return implode(' ', $words);
    }

    private static function belowHundred(int $number, bool $apocopate): string
    {
        if ($number < 30) {
            $word = self::UNITS[$number];

            if ($apocopate && $number === 1) {
                return 'UN';
            }

            if ($apocopate && $number === 21) {
                return 'VEINTIÚN';
            }

            return $word;
        }

        $tens = intdiv($number, 10);
        $units = $number % 10;

        if ($units === 0) {
            return self::TENS[$tens];
        }

        $unitWord = ($apocopate && $units === 1) ? 'UN' : self::UNITS[$units];

        return self::TENS[$tens].' Y '.$unitWord;
    }
}
