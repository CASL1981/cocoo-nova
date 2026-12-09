{{-- Orden de compra FO-400-28 v10 (Modules\Administrative\App\Support\PurchaseOrderPdf). Valores en pesos enteros.
     Decisiones del 2026-11-24 (comparado con la OC-3281 del sistema anterior): encabezado y pie se repiten en cada hoja
     (posición fija dentro de los márgenes de @page), los totales van solo al final de las líneas, subtotal por C.U. y
     firmas en blanco (se firman a mano) o, con la firma electrónica de órdenes activa, el sello de quien revisó y aprobó. El número de página lo escribe PurchaseOrderPdf::render() en la casilla
     "Página" del encabezado. --}}
@php
    $money = fn (int|float $value) => '$ '.number_format($value, 0, ',', '.');
    $reviewSignature = $order->signatureFor(\App\Enums\SignatureStep::PurchaseOrderReview);
    $approvalSignature = $order->signatureFor(\App\Enums\SignatureStep::PurchaseOrderApproval);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden de compra {{ $order->displayNumber() }}</title>
    <style>
        @page { margin: 222px 30px 250px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.4px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 0.6px solid #333; padding: 3px 4px; vertical-align: middle; }
        th { background: #e8e8e8; font-weight: bold; text-align: center; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .title { font-size: 12px; font-weight: bold; text-align: center; }
        .muted { color: #444; }
        .mt { margin-top: 6px; }
        .plain td { border: 0; }
        .group td { background: #f4f4f4; font-weight: bold; }
        .totals td { border: 0; }
        .totals td.amount { border: 0.6px solid #333; }
        .sign { height: 52px; border: 0; border-bottom: 0.6px solid #333; vertical-align: bottom; padding: 0 2px 2px; }
        /* Sello de firma electrónica (mismo diseño del FO-300-01, pdf/partials/signature-stamp) */
        .stamp { margin: 0; padding: 2px 6px 3px 9px; text-align: left; color: #111; border-left: 1.4pt solid #1d3f91; border-top: 1.4pt solid #1d3f91; border-bottom: 1.4pt solid #1d3f91; border-top-left-radius: 9px; border-bottom-left-radius: 9px; }
        .stamp-title { font-size: 5.4pt; color: #555; }
        .stamp-name { font-size: 7.2pt; font-weight: bold; }
        .stamp-line { font-size: 5.8pt; font-weight: bold; }
        .stamp-position { font-size: 5.4pt; }
        .stamp-foot { font-size: 5.2pt; color: #333; text-align: right; }
        .sign-gap { border: 0; width: 4%; }
        header { position: fixed; top: -200px; left: 0; right: 0; height: 190px; }
        footer { position: fixed; bottom: -230px; left: 0; right: 0; height: 223px; }
        .watermark { position: fixed; top: 30%; left: 8%; font-size: 90px; color: rgba(200, 0, 0, 0.12); transform: rotate(-30deg); font-weight: bold; }
    </style>
</head>
<body>
    @if ($draft)<div class="watermark">BORRADOR</div>@endif

    <header>
        <table>
            <tr>
                <td style="width: 22%" class="center" rowspan="2">
                    @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 46px; max-width: 120px;"><br>@endif
                    <span class="bold">NIT {{ $company->nit }}</span>
                </td>
                <td class="title" colspan="3">ORDEN DE COMPRA<br><span style="font-size: 9px">{{ $company->legal_name }}</span></td>
            </tr>
            <tr>
                <td class="center"><span class="muted">Código</span><br>{{ $form['code'] }}</td>
                <td class="center"><span class="muted">Versión</span><br>{{ $form['version'] }}</td>
                <td class="center"><span class="muted">Fecha de Emisión</span><br>{{ $form['issued_on'] }}</td>
            </tr>
        </table>

        <p class="bold mt">Favor citar el No. de la Orden de Compra en la Factura.</p>

        <table>
            <tr>
                <th style="width: 40%">Proveedor</th><th>NIT</th><th>Fecha</th><th>No. de la O. C.</th><th style="width: 14%">Página</th>
            </tr>
            <tr>
                <td>{{ $order->provider_name }}</td>
                <td class="center">{{ $order->provider_nit }}</td>
                <td class="center">{{ $order->order_date->format('d/m/Y') }}</td>
                <td class="center bold">{{ $order->number ?? 'Sin número' }}</td>
                <td class="center">&nbsp;</td>
            </tr>
        </table>

        <p class="mt">C.U: Centro de utilidad para el cual {{ $company->legal_name }} realiza el pedido. Favor realizar una factura por cada C.U.<br>
            Objeto: Sírvase suministrar los siguientes elementos que a continuación se detallan:</p>
    </header>

    <footer>
        <table>
            <tr><td><span class="bold">Condiciones de pago:</span> {{ $order->payment_condition }} &nbsp;&nbsp; <span class="bold">Plazo:</span> {{ $order->payment_term }}</td></tr>
        </table>

        <table class="mt">
            <tr><th style="width: 65%">SITIO DE ENTREGA</th><th>TIEMPO DE ENTREGA</th></tr>
            <tr><td>{{ $order->delivery_place }}</td><td>{{ $order->delivery_time }}</td></tr>
        </table>

        <table class="mt">
            <tr>
                <td class="sign">@if ($reviewSignature)@include('pdf.partials.signature-stamp', ['electronic' => $reviewSignature])@endif</td>
                <td class="sign-gap"></td>
                <td class="sign">@if ($approvalSignature)@include('pdf.partials.signature-stamp', ['electronic' => $approvalSignature])@endif</td>
                <td class="sign-gap"></td><td class="sign"></td>
            </tr>
            <tr class="plain">
                <td class="center bold">Revisado</td><td></td><td class="center bold">Aprobado</td><td></td><td class="center bold">Aceptado</td>
            </tr>
        </table>

        <p class="center mt">Con la firma de la presente orden declaro bajo la gravedad del juramento que no me encuentro incurso en ninguna de las causales de inhabilidad e incompatibilidades consagradas en la Constitución y en la Ley</p>

        <p class="center muted">
            @if ($company->email)E-MAIL: {{ $company->email }}<br>@endif
            {{ $company->address }} {{ $company->city }}@if ($company->phone) · Tel: {{ $company->phone }}@endif
        </p>
    </footer>

    <main>
        <table>
            <thead>
                <tr>
                    <th style="width: 7%">C.U</th><th style="width: 11%">Unidad</th><th style="width: 7%">Cant.</th><th>Descripción</th>
                    <th style="width: 12%">Marca</th><th style="width: 12%">Valor Unitario</th><th style="width: 12%">Valor Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($groups as $group)
                    @foreach ($group['items'] as $item)
                        <tr>
                            <td class="center">{{ $group['label'] }}</td>
                            <td>{{ $item->unit }}</td>
                            <td class="center">{{ number_format($item->quantity) }}</td>
                            <td>{{ $item->description }}</td>
                            <td>{{ $item->brand }}</td>
                            <td class="right">{{ $money((float) $item->unit_price) }}</td>
                            <td class="right">{{ $money($item->subtotal) }}</td>
                        </tr>
                    @endforeach
                    @if ($groups->count() > 1)
                        <tr class="group"><td colspan="6" class="right">Subtotal C.U. {{ $group['label'] }}</td><td class="right">{{ $money($group['subtotal']) }}</td></tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        {{-- Totales solo al final de las líneas, con la observación a la izquierda (como el formato anterior). --}}
        <table class="totals" style="page-break-inside: avoid">
            <tr>
                <td rowspan="{{ count($vatByRate) + 2 }}" style="width: 76%; vertical-align: top" class="bold">{{ $order->observations }}</td>
                <td class="bold right" style="width: 12%">Subtotal</td><td class="right bold amount" style="width: 12%">{{ $money($order->subtotal) }}</td>
            </tr>
            @foreach ($vatByRate as $rate => $amount)
                <tr><td class="bold right">IVA ({{ $rate }}%)</td><td class="right amount">{{ $money($amount) }}</td></tr>
            @endforeach
            <tr><td class="bold right">TOTAL</td><td class="right bold amount">{{ $money($order->total) }}</td></tr>
        </table>
    </main>
</body>
</html>
