{{--
    Sello de firma electrónica del PDF (modelo doc/modelo de firma.png, mejorado): firmante, identificación,
    cargo, fecha y hora, paso (si se indica) y código de verificación. Variables: $electronic (ElectronicSignature)
    y opcional $caption (ej. "Aprobación comercial" cuando la casilla tiene varias firmas).
--}}
<div class="stamp">
    <div class="stamp-title">Firmado electrónicamente por:</div>
    <div class="stamp-name">{{ $electronic->signer_name }}</div>
    <div class="stamp-line">CC {{ $electronic->signer_identification }}</div>
    @if ($electronic->signer_position)
        <div class="stamp-line stamp-position">{{ mb_strtoupper($electronic->signer_position) }}</div>
    @endif
    <div class="stamp-foot">
        {{ $electronic->signed_at->format('d/m/Y H:i') }}{{ ($caption ?? null) ? ' · '.$caption : '' }}<br>
        Código de verificación: <strong>{{ $electronic->verification_code }}</strong>
    </div>
</div>
