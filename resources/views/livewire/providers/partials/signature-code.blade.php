{{-- Código de la firma electrónica de un paso (si se firmó en el sistema con contraseña). Variable: $electronic (ElectronicSignature|null). --}}
@if ($electronic)
    <span class="signature-code" title="Firmado electrónicamente el {{ $electronic->signed_at->format('d/m/Y H:i') }}">
        <i class="bi bi-patch-check-fill" aria-hidden="true"></i> Firma electrónica {{ $electronic->signed_at->format('H:i') }} · {{ $electronic->verification_code }}
    </span>
@endif
