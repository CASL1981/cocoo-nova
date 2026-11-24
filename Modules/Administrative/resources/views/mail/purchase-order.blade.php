{{-- Cuerpo del correo de la orden de compra al proveedor (PurchaseOrderMail). --}}
<p>Señores <strong>{{ $order->provider_name }}</strong>:</p>

<p>Adjuntamos la orden de compra <strong>No. {{ $order->displayNumber() }}</strong> del {{ $order->order_date->format('d/m/Y') }}
    por un total de <strong>$ {{ number_format($order->total, 0, ',', '.') }}</strong>.</p>

<ul>
    <li>Sitio de entrega: {{ $order->delivery_place }}</li>
    @if ($order->delivery_time)<li>Tiempo de entrega: {{ $order->delivery_time }}</li>@endif
    <li>Favor citar el número de la orden de compra en la factura y realizar una factura por cada C.U.</li>
</ul>

<p>Cordialmente,<br>{{ $company->legal_name }}@if ($company->phone)<br>Tel: {{ $company->phone }}@endif @if ($company->email)<br>{{ $company->email }}@endif</p>
