# Fiscal Honduras (SAR) para AureusERP

Plugin que convierte las facturas y notas de crédito de clientes de AureusERP en documentos fiscales válidos en Honduras (modalidad autoimpresor por sistema computarizado). Se basa en el Reglamento del Régimen de Facturación, Acuerdo 481-2017 y sus reformas.

- Establecimientos y puntos de emisión con códigos del SAR. Cada punto se asocia a un diario de ventas.
- CAI por punto y tipo de documento, con rango autorizado, fecha límite (máx. 1 año) y avisos de renovación.
- Número NNN-NNN-NN-NNNNNNNN asignado al confirmar, sin saltos ni duplicados.
- Validaciones del art. 11: RTN, consumidor final sobre L 10,000, exonerados y discriminación por tarifa de ISV.
- Formato de impresión SAR (original y copia), importe en letras y leyenda ANULADA.
- Anulación sin borrar y nota de crédito ligada a la factura original.
- Documentos inmutables con bitácora.

Estado del cumplimiento y pendientes: [docs/CUMPLIMIENTO-SAR.md](docs/CUMPLIMIENTO-SAR.md).

## Instalación

```bash
php artisan fiscal-honduras:install
```

Requiere los plugins `accounts` e `invoices` (los instala si faltan) y siembra los impuestos ISV 15 %, ISV 18 %, Exento, Exonerado y Tasa cero.

## Puesta en marcha

1. **Facturas → Fiscal Honduras (SAR) → Datos del emisor:** RTN, razón social, dirección, teléfono y correo del contrato de adhesión. Active «Exigir facturación SAR».
2. **Establecimientos:** casa matriz `000` y sucursales, con su dirección.
3. **Puntos de emisión:** código del SAR y diario de ventas. Use un diario por caja.
4. **CAI y rangos:** registre cada CAI con su rango y fecha límite.
5. **Clasificación de impuestos:** asigne la clasificación SAR a cualquier impuesto de venta que no la tenga.

Al confirmar una factura en un diario asociado se asigna el número fiscal. El panel «Datos fiscales SAR» de la factura muestra qué falta antes de emitir, permite capturar los datos del consumidor final o del exonerado, imprimir y anular.

## Tests

```bash
php vendor/bin/pest plugins/factunet/fiscal-honduras/tests
```

Usan la base del `.env.testing` (MariaDB, no SQLite, porque la asignación del correlativo usa `lockForUpdate`).
