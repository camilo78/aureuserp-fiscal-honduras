<?php

use Factunet\FiscalHonduras\Enums\DocumentType;
use Factunet\FiscalHonduras\Support\AmountInWords;
use Factunet\FiscalHonduras\Support\FiscalNumber;
use Factunet\FiscalHonduras\Support\Rtn;

it('writes amounts in Honduran Spanish words', function (float $amount, string $expected) {
    expect(AmountInWords::lempiras($amount))->toBe($expected);
})->with([
    [0, 'CERO LEMPIRAS CON 00/100'],
    [1, 'UN LEMPIRA CON 00/100'],
    [21, 'VEINTIÚN LEMPIRAS CON 00/100'],
    [31.05, 'TREINTA Y UN LEMPIRAS CON 05/100'],
    [100, 'CIEN LEMPIRAS CON 00/100'],
    [101, 'CIENTO UN LEMPIRAS CON 00/100'],
    [115, 'CIENTO QUINCE LEMPIRAS CON 00/100'],
    [1000, 'MIL LEMPIRAS CON 00/100'],
    [13225.5, 'TRECE MIL DOSCIENTOS VEINTICINCO LEMPIRAS CON 50/100'],
    [21000, 'VEINTIÚN MIL LEMPIRAS CON 00/100'],
    [1000000, 'UN MILLÓN DE LEMPIRAS CON 00/100'],
    [2500000.99, 'DOS MILLONES QUINIENTOS MIL LEMPIRAS CON 99/100'],
    [999999999.99, 'NOVECIENTOS NOVENTA Y NUEVE MILLONES NOVECIENTOS NOVENTA Y NUEVE MIL NOVECIENTOS NOVENTA Y NUEVE LEMPIRAS CON 99/100'],
]);

it('formats and parses the 16-digit SAR number', function () {
    expect(FiscalNumber::format('000', '001', DocumentType::FACTURA, 1))->toBe('000-001-01-00000001')
        ->and(FiscalNumber::format('002', '010', DocumentType::NOTA_CREDITO, 99999999))->toBe('002-010-06-99999999')
        ->and(FiscalNumber::parse('000-001-01-00000042'))->toBe([
            'establishment'  => '000',
            'emission_point' => '001',
            'type'           => '01',
            'sequence'       => 42,
        ]);
});

it('rejects sequences outside 1..99999999', function (int $sequence) {
    FiscalNumber::format('000', '001', DocumentType::FACTURA, $sequence);
})->with([0, 100000000])->throws(InvalidArgumentException::class);

it('uses the document codes of the consolidated regulation', function () {
    expect(DocumentType::FACTURA->value)->toBe('01')
        ->and(DocumentType::RECIBO_HONORARIOS->value)->toBe('04')
        ->and(DocumentType::COMPROBANTE_RETENCION->value)->toBe('05')
        ->and(DocumentType::NOTA_CREDITO->value)->toBe('06')
        ->and(DocumentType::NOTA_DEBITO->value)->toBe('07')
        ->and(DocumentType::GUIA_REMISION->value)->toBe('08')
        ->and(DocumentType::FACTURA_PREVALORADA->value)->toBe('10')
        ->and(DocumentType::BOLETA_COMPRA->value)->toBe('11')
        ->and(DocumentType::CONSTANCIA_DONACION->value)->toBe('12');
});

it('validates and formats the RTN', function () {
    expect(Rtn::isValid('0801-1990-123456'))->toBeTrue()
        ->and(Rtn::isValid('08011990123456'))->toBeTrue()
        ->and(Rtn::isValid('0801199012345'))->toBeFalse()
        ->and(Rtn::isValid('00000000000000'))->toBeFalse()
        ->and(Rtn::isValid(null))->toBeFalse()
        ->and(Rtn::format('08011990123456'))->toBe('0801-1990-123456');
});
