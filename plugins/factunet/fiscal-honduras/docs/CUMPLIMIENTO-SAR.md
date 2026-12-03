# Cumplimiento del Régimen de Facturación (SAR Honduras)

Base legal revisada el 2026-12-02 con el **texto consolidado oficial del SAR**: Reglamento del Régimen de Facturación, Otros Documentos Fiscales y Registro Fiscal de Imprentas, **Acuerdo 481-2017**, reformado por los Acuerdos **609-2017**, **725-2018** y **817-2018**. En el sitio del SAR no aparece ningún acuerdo de facturación posterior, salvo el 231-2020, que fue transitorio para 2020. La facturación electrónica (arts. 54 y 57) todavía no es obligatoria: SEFIN no ha publicado el calendario.

> Las notas de junio de 2026 tenían varios códigos de documento equivocados. Los correctos, según el texto consolidado, están en `src/Enums/DocumentType.php`: 01 Factura, 03 Ticket, 04 Recibo por Honorarios, **05 Comprobante de Retención**, **06 Nota de Crédito**, **07 Nota de Débito**, **08 Guía de Remisión**, **10 Factura Prevalorada**, **11 Boleta de Compra** y **12 Constancia de Donación**.

## Lo que ya cubre el plugin (v0.1)

| Requisito | Artículo | Cómo se cumple |
|---|---|---|
| Datos del emisor: RTN, razón social, nombre comercial, dirección de la casa matriz y del establecimiento, teléfono y correo del contrato de adhesión | 10.1 | Pantalla «Datos del emisor» y dirección por establecimiento; se guardan en el documento emitido |
| Denominación del documento | 10.2 | «Factura» / «Nota de Crédito» en el PDF |
| CAI, fecha límite de emisión y rango autorizado vigentes | 10.3–10.5 | Pantalla «CAI y rangos»; se imprimen los vigentes al emitir |
| Destino de los ejemplares | 10.6 | Original: Cliente / Copia: Obligado tributario emisor, en dos páginas idénticas (art. 38) |
| Número de 16 dígitos NNN-NNN-NN-NNNNNNNN, casa matriz 000, correlativo desde 00000001 | 10.7 | `FiscalNumber` y `CaiAllocator` |
| Datos del adquirente exonerado (OCE, Registro de Exonerados, SAG) | 10.8, 11.4 | Panel fiscal de la factura; obligatorios si hay líneas exoneradas; no se puede cobrar ISV a un exonerado |
| Descuentos y rebajas | 10.10, 11.1.l | Por línea y en totales |
| Cliente con RTN válido para crédito fiscal | 11.1.a–b | Se valida el formato del RTN (14 dígitos) |
| Consumidor final: nombre o leyenda «CONSUMIDOR FINAL» | 11.2.a | Automático si el cliente no tiene RTN |
| Identificación obligatoria sobre L 10,000.00 | 11, párr. final | Exige nombre, tipo y número de documento; el umbral es configurable por si SEFIN lo cambia |
| Discriminar exento, exonerado, tasa cero, gravado 15 %, gravado 18 % e ISV por tarifa | 11.1.g–i | `TaxBreakdown` + clasificación SAR de cada impuesto; se siembran ISV 15 %, ISV 18 %, Exento, Exonerado y Tasa cero |
| Lempira o «L» e importe en letras | 11.1.j–k | `AmountInWords` («… LEMPIRAS CON 00/100») |
| Moneda extranjera con tasa de cambio | 11, párr. | Se imprime la tasa de la fecha de emisión |
| Exportación con tasa cero | 12 | Impuesto «Tasa cero (exportación)» |
| Momento de emisión, sin fechas futuras | 14 | Se rechaza una fecha de factura posterior a hoy |
| Nota de crédito ligada al comprobante: CAI, número y fecha del original, motivo, firma de quien recibe | 25–26 | Solo desde «Revertir» sobre una factura emitida; el motivo es obligatorio; el total acumulado de notas no puede pasar el de la factura |
| Copias idénticas al original | 38 | Las dos páginas salen del mismo registro inmutable |
| Anulación con leyenda «ANULADA», sin borrar | 41 | Acción «Anular»: el número no se reutiliza; marca de agua ANULADA; el asiento se cancela |
| Conservación ordenada | 43 | Los documentos y su bitácora no se pueden modificar ni borrar (modelo y claves foráneas `restrict`) |
| Autorización por punto de emisión y tipo de documento | 59, 61 | Un CAI por punto + tipo; un diario de ventas por punto («una caja = un diario») |
| Vigencia máxima de un año | 62 | Validación en el formulario del CAI |
| Nueva solicitud dentro de los 2 meses previos | 59 | El CAI pasa a «Por renovar» a 60 días del vencimiento o al 80 % de uso; aviso en el menú |
| Integración con un sistema contable | 53.1 | Corre dentro de AureusERP: el número fiscal se asigna en la misma transacción que el asiento |
| Seguridad y controles de auditoría | 53.2 | Bitácora por documento (emitido, impreso, anulado); bloqueo de «volver a borrador» y «cancelar» |
| Persistencia de la información histórica | 53.3 | Copia inmutable de emisor, CAI, cliente, líneas y totales en cada documento |
| Sin saltos ni duplicados en la numeración | 10.7 | Bloqueo de fila del CAI (`SELECT … FOR UPDATE`), índices únicos y rollback si la publicación falla |

## Lo que falta para cumplir por completo

Ordenado por prioridad. Lo marcado **(bloqueante)** debe estar listo antes de emitir facturas reales.

### Funcionalidad

1. **(bloqueante) Reemplazar el PDF y el correo nativos de AureusERP.** «Vista previa» e «Imprimir y enviar» todavía generan la factura de AureusERP, que no cumple el formato SAR. El correo al cliente debe adjuntar el PDF SAR, y esos botones deben ocultarse o redirigirse cuando la empresa tiene SAR activo. También hay que ocultar «Restablecer a borrador» en documentos emitidos (hoy se bloquea con un mensaje, pero el botón sigue visible).
2. **(bloqueante) Punto de venta (plugin `point-of-sale`).** Verificar que las ventas de caja generen facturas por un diario asociado a un punto de emisión, o adaptar el POS. Si se imprime en papel térmico, el art. 38 exige una certificación del proveedor (conservación de 5 años) y resúmenes de ventas.
3. **(bloqueante) Registro de documentos de contingencia (art. 55).** Hace falta poder registrar los preimpresos de imprenta usados durante una caída del sistema: sus CAI de modalidad imprenta, los datos de la imprenta (art. 10.9) y la captura posterior de cada documento.
4. **Notificación de documentos no utilizados (art. 42):** un reporte de los rangos sobrantes cuando vence el CAI, se cierra un punto o un establecimiento, o hay robo o deterioro, con aviso dentro de los **10 días hábiles del mes siguiente**. Si no se notifican, el SAR **los considera emitidos**.
5. **Libro de ventas y reportes para las declaraciones:** ventas por tarifa de ISV, detalle de clientes con RTN, consumidores finales agrupados y exportaciones, para la declaración mensual del ISV. Exportable e imprimible.
6. **Compras y crédito fiscal (arts. 37 y 39):** en las facturas de proveedor, registrar el CAI, el número de 16 dígitos y el RTN del proveedor; validarlos (formato y, a mano, con el Validador de Documentos Fiscales del SAR); preparar la **Declaración Mensual de Compras (DMC)**.
7. **Archivo de texto para el SAR (art. 53.5):** exportación TXT/CSV de los documentos emitidos para «almacenamiento y traslado» a la Administración Tributaria.
8. **Nota de débito (07)**, arts. 27–28. AureusERP no tiene un tipo de asiento de nota de débito: hay que definir cómo se crea (factura de ajuste ligada a la original).
9. **Comprobante de retención (05)**, arts. 33–35, para clientes que son agentes de retención (ISR sobre honorarios, retenciones de tarjetas, etc.). Uno por retención; firma y sello del agente.
10. **Guía de remisión (08)**, arts. 29–32, ligada a los traslados de inventario.
11. **Boleta de compra (11)**, arts. 20–22, para compras de mano de obra no calificada a personas naturales. Límite del 5 % de los gastos deducibles.
12. **Uso temporal de documentos (art. 40):** consignar los cambios de dirección o nombre comercial, y los datos de ferias o eventos.
13. **Código QR opcional (art. 36)** con número, CAI, RTN y total, para facilitar la verificación.

### Técnico y de operación

14. **Inmutabilidad a nivel de base de datos:** triggers de MariaDB que impidan UPDATE (salvo anulación) y DELETE en `fiscal_hn_documents` y `fiscal_hn_document_logs`, y un usuario de base de datos sin esos permisos en producción. Hoy el bloqueo es solo del modelo Eloquent.
15. **Respaldos con conservación de 5 años** (prescripción del Código Tributario), por cliente y con prueba de restauración.
16. **Redondeo de caja:** las facturas con líneas de redondeo de AureusERP pueden no cuadrar con el desglose fiscal; hoy se rechazan con un mensaje claro.
17. **Traducción:** las etiquetas del plugin están solo en español; agregar archivos `lang/` si se ofrece el sistema en otros idiomas.
18. **Permisos (Filament Shield):** políticas para que solo los roles autorizados configuren CAI y anulen documentos.
19. **Facturación electrónica (arts. 54 y 57):** cuando el SAR publique el calendario y la documentación técnica (CAEE), conectar la emisión al servicio del SAR.

### Trámites del contribuyente (no son de software, pero el sistema debe dar la información)

20. **Inscripción en la modalidad autoimpresor por sistema computarizado (art. 47):** cada cliente registra el software, el establecimiento donde está el servidor y sus puntos de emisión. FactuNet debe entregarle una ficha técnica (nombre, versión y descripción del sistema).
21. **Declaración jurada (art. 53)** de que el sistema cumple los numerales 1 a 5, antes de que el SAR autorice la modalidad.
22. **Contrato de adhesión y correo notificado (arts. 10.1.f y 45):** el correo que se imprime debe ser el registrado en ese contrato.
23. **Verificar el comportamiento tributario** antes de pedir cada CAI (art. 63): el SAR puede limitar o negar la autorización.
