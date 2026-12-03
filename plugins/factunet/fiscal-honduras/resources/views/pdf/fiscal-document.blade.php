@php
    use Factunet\FiscalHonduras\Support\Rtn;
    use Factunet\FiscalHonduras\Enums\DocumentType;

    /** @var \Factunet\FiscalHonduras\Models\FiscalDocument $document */
    $symbol = $document->currency_code === 'HNL' ? 'L' : $document->currency_code;
    $money = fn ($value) => $symbol . ' ' . number_format((float) $value, 2);
    $isCreditNote = $document->document_type === DocumentType::NOTA_CREDITO;
    $customerIdLabel = $document->customer_rtn ? 'RTN' : ($document->customer_id_type ? \Factunet\FiscalHonduras\Enums\IdentificationType::tryFrom($document->customer_id_type)?->label() : 'RTN');
    $customerId = $document->customer_rtn ? Rtn::format($document->customer_rtn) : $document->customer_id_number;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $document->document_type->label() }} {{ $document->number }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #111; }
        .page { position: relative; }
        .page + .page { page-break-before: always; }
        table { width: 100%; border-collapse: collapse; }
        .header td { vertical-align: top; }
        .issuer-name { font-size: 14px; font-weight: bold; }
        .trade-name { font-size: 11px; }
        .doc-box { border: 1.5px solid #111; padding: 6px 8px; text-align: center; }
        .doc-title { font-size: 15px; font-weight: bold; text-transform: uppercase; letter-spacing: .5px; }
        .doc-number { font-size: 12px; font-weight: bold; font-family: DejaVu Sans Mono, monospace; margin-top: 3px; }
        .muted { color: #444; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .fiscal { margin-top: 8px; border: 1px solid #999; padding: 5px 8px; }
        .fiscal td { padding: 1px 4px; }
        .customer { margin-top: 8px; border: 1px solid #999; }
        .customer td { padding: 3px 6px; border-bottom: 1px solid #ddd; }
        .label { color: #444; width: 120px; }
        .lines { margin-top: 10px; }
        .lines th { background: #eee; border: 1px solid #999; padding: 4px; font-size: 9px; }
        .lines td { border-left: 1px solid #999; border-right: 1px solid #999; padding: 3px 4px; }
        .lines tr:last-child td { border-bottom: 1px solid #999; }
        .num { text-align: right; white-space: nowrap; }
        .totals { margin-top: 8px; }
        .totals td { padding: 2px 6px; }
        .totals .grand td { border-top: 1.5px solid #111; font-weight: bold; font-size: 11px; }
        .words { margin-top: 8px; padding: 5px 8px; border: 1px solid #999; }
        .footer { margin-top: 12px; font-size: 8.5px; }
        .copy-label { text-align: right; font-weight: bold; font-size: 10px; margin-bottom: 4px; }
        .voided { position: absolute; top: 300px; left: 40px; width: 100%; text-align: center; font-size: 96px; font-weight: bold; color: rgba(200, 0, 0, .22); transform: rotate(-28deg); }
        .signature td { padding-top: 26px; }
        .signature .line { border-top: 1px solid #111; text-align: center; padding-top: 2px; }
    </style>
</head>
<body>
@foreach ($copies as $copyName => $copyDestination)
    <div class="page">
        @if ($document->isVoided())
            <div class="voided">ANULADA</div>
        @endif

        <div class="copy-label">{{ mb_strtoupper($copyName) }}: {{ mb_strtoupper($copyDestination) }}</div>

        <table class="header">
            <tr>
                <td style="width: 62%;">
                    <div class="issuer-name">{{ $document->issuer_legal_name }}</div>
                    @if ($document->issuer_trade_name)
                        <div class="trade-name">{{ $document->issuer_trade_name }}</div>
                    @endif
                    <div><strong>RTN:</strong> <span class="mono">{{ Rtn::format($document->issuer_rtn) }}</span></div>
                    <div><strong>Casa matriz:</strong> {{ $document->issuer_main_address }}</div>
                    @if (trim($document->issuer_branch_address) !== trim($document->issuer_main_address))
                        <div><strong>Establecimiento {{ $document->establishment_code }}:</strong> {{ $document->issuer_branch_address }}</div>
                    @endif
                    <div><strong>Tel.:</strong> {{ $document->issuer_phone }} &nbsp; <strong>Correo:</strong> {{ $document->issuer_email }}</div>
                </td>
                <td style="width: 38%;">
                    <div class="doc-box">
                        <div class="doc-title">{{ $document->document_type->label() }}</div>
                        <div class="doc-number">No. {{ $document->number }}</div>
                    </div>
                    <table class="fiscal">
                        <tr><td class="muted">CAI:</td><td class="mono" style="font-size: 8.5px;">{{ $document->cai }}</td></tr>
                        <tr><td class="muted">Rango autorizado:</td><td class="mono" style="font-size: 8.5px;">{{ $document->range_from }}<br>al {{ $document->range_to }}</td></tr>
                        <tr><td class="muted">Fecha límite de emisión:</td><td><strong>{{ $document->cai_deadline_date->format('d/m/Y') }}</strong></td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <table class="customer">
            <tr>
                <td class="label">Fecha de emisión:</td>
                <td><strong>{{ $document->issue_date->format('d/m/Y') }}</strong></td>
                <td class="label">{{ $customerIdLabel }}:</td>
                <td class="mono">{{ $customerId ?: '—' }}</td>
            </tr>
            <tr>
                <td class="label">Cliente:</td>
                <td colspan="3"><strong>{{ $document->customer_name }}</strong></td>
            </tr>
            @if ($document->customer_address)
                <tr>
                    <td class="label">Dirección:</td>
                    <td colspan="3">{{ $document->customer_address }}</td>
                </tr>
            @endif
            @if ($document->exempt_purchase_order || $document->exonerated_registry || $document->sag_registry)
                <tr>
                    <td class="label">Adquirente exonerado:</td>
                    <td colspan="3">
                        @if ($document->exempt_purchase_order) No. Orden de Compra Exenta: <span class="mono">{{ $document->exempt_purchase_order }}</span> &nbsp; @endif
                        @if ($document->exonerated_registry) No. Constancia Registro de Exonerados: <span class="mono">{{ $document->exonerated_registry }}</span> &nbsp; @endif
                        @if ($document->sag_registry) No. Registro SAG: <span class="mono">{{ $document->sag_registry }}</span> @endif
                    </td>
                </tr>
            @endif
            @if ($isCreditNote)
                <tr>
                    <td class="label">Comprobante que ajusta:</td>
                    <td colspan="3">
                        No. <span class="mono">{{ $document->reference_number }}</span>
                        &nbsp; CAI: <span class="mono">{{ $document->reference_cai }}</span>
                        &nbsp; Fecha: {{ $document->reference_date?->format('d/m/Y') }}
                    </td>
                </tr>
                <tr>
                    <td class="label">Motivo:</td>
                    <td colspan="3">{{ $document->reason }}</td>
                </tr>
            @endif
            @if ($document->exchange_rate)
                <tr>
                    <td class="label">Tasa de cambio:</td>
                    <td colspan="3">1 {{ $document->currency_code }} = L {{ number_format((float) $document->exchange_rate, 4) }} a la fecha de emisión</td>
                </tr>
            @endif
        </table>

        <table class="lines">
            <thead>
                <tr>
                    <th style="width: 9%;">Cant.</th>
                    <th>Descripción</th>
                    <th style="width: 14%;">Precio unitario</th>
                    <th style="width: 12%;">Descuento</th>
                    <th style="width: 15%;">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($document->lines as $line)
                    <tr>
                        <td class="num">{{ rtrim(rtrim(number_format($line['quantity'], 4, '.', ','), '0'), '.') }}</td>
                        <td>
                            {{ $line['description'] }}
                            @if (in_array($line['fiscal_class'], ['exento', 'exonerado', 'tasa_cero']))
                                <span class="muted">({{ \Factunet\FiscalHonduras\Enums\FiscalClass::from($line['fiscal_class'])->label() }})</span>
                            @elseif ($line['fiscal_class'] === 'gravado_18')
                                <span class="muted">(ISV 18 %)</span>
                            @endif
                        </td>
                        <td class="num">{{ $money($line['unit_price']) }}</td>
                        <td class="num">{{ $money($line['discount']) }}</td>
                        <td class="num">{{ $money($line['subtotal']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table>
            <tr>
                <td style="width: 55%; vertical-align: top;">
                    <div class="words"><strong>Son:</strong> {{ $document->total_in_words }}</div>
                    @if ($isCreditNote)
                        <table class="signature">
                            <tr>
                                <td style="width: 48%;"><div class="line">Recibido por (nombres y apellidos)</div></td>
                                <td style="width: 4%;"></td>
                                <td style="width: 48%;"><div class="line">Identidad y firma</div></td>
                            </tr>
                        </table>
                    @endif
                </td>
                <td style="width: 45%;">
                    <table class="totals">
                        <tr><td>Descuentos y rebajas otorgados</td><td class="num">{{ $money($document->discount_total) }}</td></tr>
                        <tr><td>Importe exento</td><td class="num">{{ $money($document->subtotal_exempt) }}</td></tr>
                        <tr><td>Importe exonerado</td><td class="num">{{ $money($document->subtotal_exonerated) }}</td></tr>
                        <tr><td>Importe gravado con tasa cero</td><td class="num">{{ $money($document->subtotal_zero_rate) }}</td></tr>
                        <tr><td>Importe gravado 15 %</td><td class="num">{{ $money($document->subtotal_taxed_15) }}</td></tr>
                        <tr><td>Importe gravado 18 %</td><td class="num">{{ $money($document->subtotal_taxed_18) }}</td></tr>
                        <tr><td>ISV 15 %</td><td class="num">{{ $money($document->isv_15) }}</td></tr>
                        <tr><td>ISV 18 %</td><td class="num">{{ $money($document->isv_18) }}</td></tr>
                        <tr class="grand"><td>TOTAL A PAGAR</td><td class="num">{{ $money($document->total) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="footer">
            <div>
                <strong>Destino de los ejemplares:</strong>
                @foreach ($copies as $name => $destination)
                    {{ $name }}: {{ $destination }}@if (! $loop->last); @endif
                @endforeach
            </div>
            @if ($document->is_final_consumer && ! $isCreditNote)
                <div class="muted">Venta a consumidor final: este documento no sustenta crédito fiscal.</div>
            @endif
            @if ($document->isVoided())
                <div><strong>ANULADA</strong> el {{ $document->voided_at?->format('d/m/Y') }}: {{ $document->void_reason }}</div>
            @endif
            <div class="muted">Documento emitido por sistema computarizado (modalidad autoimpresor).</div>
        </div>
    </div>
@endforeach
</body>
</html>
