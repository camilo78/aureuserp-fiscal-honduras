<?php

namespace Factunet\FiscalHonduras\Enums;

/**
 * Tipos de documento fiscal y su código de dos dígitos en la numeración
 * NNN-NNN-NN-NNNNNNNN.
 *
 * Fuente: Texto consolidado del Reglamento del Régimen de Facturación
 * (Acuerdo 481-2017, reformas 609-2017, 725-2018 y 817-2018), arts. 10.7.c,
 * 15.6.c, 17.4, 18.7.c, 20.5.c, 23.7.c, 25.5.c, 27.5.c, 29.4.c y 33.5.c.
 */
enum DocumentType: string
{
    case FACTURA = '01';
    case TICKET = '03';
    case RECIBO_HONORARIOS = '04';
    case COMPROBANTE_RETENCION = '05';
    case NOTA_CREDITO = '06';
    case NOTA_DEBITO = '07';
    case GUIA_REMISION = '08';
    case FACTURA_PREVALORADA = '10';
    case BOLETA_COMPRA = '11';
    case CONSTANCIA_DONACION = '12';

    /** Denominación literal que debe aparecer en el documento. */
    public function label(): string
    {
        return match ($this) {
            self::FACTURA               => 'Factura',
            self::TICKET                => 'Ticket',
            self::RECIBO_HONORARIOS     => 'Recibo por Honorarios Profesionales',
            self::COMPROBANTE_RETENCION => 'Comprobante de Retención',
            self::NOTA_CREDITO          => 'Nota de Crédito',
            self::NOTA_DEBITO           => 'Nota de Débito',
            self::GUIA_REMISION         => 'Guía de Remisión',
            self::FACTURA_PREVALORADA   => 'Factura Prevalorada',
            self::BOLETA_COMPRA         => 'Boleta de Compra',
            self::CONSTANCIA_DONACION   => 'Constancia de Donación',
        };
    }

    /**
     * Destino de los ejemplares (original y copia) que exige el formato.
     *
     * @return array<string, string>
     */
    public function copies(): array
    {
        return match ($this) {
            self::GUIA_REMISION => [
                'Original' => 'Destinatario',
                'Copia 1'  => 'Emisor',
                'Copia 2'  => 'Administración Tributaria',
            ],
            self::BOLETA_COMPRA       => ['Original' => 'Contribuyente Adquirente', 'Copia' => 'Proveedor'],
            self::CONSTANCIA_DONACION => ['Original' => 'Donante', 'Copia' => 'Beneficiario'],
            self::FACTURA_PREVALORADA => ['Original' => 'Consumidor final', 'Base' => 'Obligado tributario emisor'],
            default                   => ['Original' => 'Cliente', 'Copia' => 'Obligado tributario emisor'],
        };
    }

    /**
     * Documentos que el sistema computarizado puede emitir como autoimpresor.
     * La Factura Prevalorada, el Recibo por Honorarios y la Constancia de
     * Donación solo se emiten por imprenta (arts. 46 y 47); el Ticket solo
     * por máquina registradora (art. 17).
     */
    public function isSelfPrintable(): bool
    {
        return ! in_array($this, [
            self::TICKET,
            self::RECIBO_HONORARIOS,
            self::FACTURA_PREVALORADA,
            self::CONSTANCIA_DONACION,
        ], true);
    }

    /** Tipos que este plugin emite hoy desde las facturas de AureusERP. */
    public static function supported(): array
    {
        return [self::FACTURA, self::NOTA_CREDITO];
    }

    /** @return array<string, string> */
    public static function options(bool $onlySelfPrintable = true): array
    {
        return collect(self::cases())
            ->filter(fn (self $type) => ! $onlySelfPrintable || $type->isSelfPrintable())
            ->mapWithKeys(fn (self $type) => [$type->value => "{$type->value} — {$type->label()}"])
            ->all();
    }
}
