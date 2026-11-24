{{-- Orden de compra FO-400-28 v10 (Modules\Administrative\App\Support\PurchaseOrderPdf). Valores en pesos enteros. --}}
@php $money = fn (int|float $value) => '$ '.number_format($value, 0, ',', '.'); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Orden de compra {{ $order->displayNumber() }}</title>
    <style>
        @page { margin: 28px 30px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.4px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 0.6px solid #333; padding: 3px 4px; vertical-align: middle; }
        th { background: #e8e8e8; font-weight: bold; text-align: center; }
        .no-border td { border: 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .title { font-size: 12px; font-weight: bold; text-align: center; }
        .muted { color: #444; }
        .mt { margin-top: 6px; }
        .group td { background: #f4f4f4; font-weight: bold; }
        .sign { height: 46px; vertical-align: bottom; text-align: center; }
        .watermark { position: fixed; top: 38%; left: 8%; font-size: 90px; color: rgba(200, 0, 0, 0.12); transform: rotate(-30deg); font-weight: bold; }
    </style>
</head>
<body>
    @if ($draft)<div class="watermark">BORRADOR</div>@endif

    <table>
        <tr>
            <td style="width: 22%" class="center" rowspan="2">
                @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 48px; max-width: 120px;"><br>@endif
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
            <th style="width: 40%">Proveedor</th><th>NIT</th><th>Fecha</th><th>No. de la O. C.</th>
        </tr>
        <tr>
            <td>{{ $order->provider_name }}</td>
            <td class="center">{{ $order->provider_nit }}</td>
            <td class="center">{{ $order->order_date->format('d/m/Y') }}</td>
            <td class="center bold">{{ $order->number ?? 'Sin número' }}</td>
        </tr>
    </table>

    <p class="mt">C.U: Centro de utilidad para el cual {{ $company->legal_name }} realiza el pedido. Favor realizar una factura por cada C.U.<br>
        Objeto: Sírvase suministrar los siguientes elementos que a continuación se detallan:</p>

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
        <tfoot>
            <tr><td colspan="5" class="no-border" style="border: 0"></td><td class="bold">Subtotal</td><td class="right bold">{{ $money($order->subtotal) }}</td></tr>
            @foreach ($vatByRate as $rate => $amount)
                <tr><td colspan="5" style="border: 0"></td><td class="bold">IVA ({{ $rate }}%)</td><td class="right">{{ $money($amount) }}</td></tr>
            @endforeach
            <tr><td colspan="5" style="border: 0"></td><td class="bold">TOTAL</td><td class="right bold">{{ $money($order->total) }}</td></tr>
        </tfoot>
    </table>

    <table class="mt">
        <tr><td><span class="bold">Condiciones de pago:</span> {{ $order->payment_condition }} &nbsp;&nbsp; <span class="bold">Plazo:</span> {{ $order->payment_term }}</td></tr>
        @if ($order->observations)<tr><td><span class="bold">Observaciones:</span> {{ $order->observations }}</td></tr>@endif
    </table>

    <table class="mt">
        <tr><th style="width: 65%">SITIO DE ENTREGA</th><th>TIEMPO DE ENTREGA</th></tr>
        <tr><td>{{ $order->delivery_place }}</td><td>{{ $order->delivery_time }}</td></tr>
    </table>

    <table class="mt">
        <tr>
            <td class="sign">{{ $order->reviewer?->fullName() }}<br>{{ $order->reviewed_at?->format('d/m/Y') }}</td>
            <td class="sign">{{ $order->approver?->fullName() }}<br>{{ $order->approved_at?->format('d/m/Y') }}</td>
            <td class="sign"></td>
        </tr>
        <tr><th>Revisado</th><th>Aprobado</th><th>Aceptado</th></tr>
        <tr><td colspan="3" class="center">Con la firma de la presente orden declaro bajo la gravedad del juramento que no me encuentro incurso en ninguna de las causales de inhabilidad e incompatibilidades consagradas en la Constitución y en la Ley</td></tr>
    </table>

    <p class="center muted mt">
        @if ($company->email)E-MAIL: {{ $company->email }} · @endif {{ $company->address }} {{ $company->city }}
        @if ($company->phone) · Tel: {{ $company->phone }}@endif
    </p>
</body>
</html>
