{{-- Correo con el enlace para que el cliente actualice o diligencie por primera vez su formato de vinculación (CustomerFormInvitationMail). --}}
<p>Señores <strong>{{ $customerName }}</strong>:</p>

<p>{{ $company->legal_name }} les solicita {{ $isLinkage ? 'diligenciar' : 'actualizar' }} el formato de vinculación y actualización de datos de clientes ({{ $formCode }}).
    Pueden hacerlo en línea, sin usuario ni contraseña, con el siguiente enlace:</p>

<p><a href="{{ $url }}" style="display:inline-block;padding:10px 18px;background:#3a57e8;color:#fff;text-decoration:none;border-radius:6px;">{{ $isLinkage ? 'Diligenciar' : 'Actualizar' }} el formato</a></p>

<ul>
    @if ($isLinkage)
        <li>Diligencie todos los datos del formulario, incluida la información financiera del año, y cargue los anexos.</li>
    @else
        <li>El formulario trae sus datos registrados: revíselos, actualice lo que cambió y diligencie la información financiera del año.</li>
    @endif
    <li>Al abrir el enlace le enviaremos a este mismo correo un código de verificación.</li>
    <li>Al terminar, firme el formato electrónicamente (la firma lleva los datos del representante legal o de la persona natural).</li>
    <li>El enlace vence el <strong>{{ $expiresAt->format('d/m/Y') }}</strong>. No lo comparta: da acceso a la información del cliente.</li>
</ul>

<p style="font-size:12px;color:#666;">Si el botón no funciona, copie esta dirección en el navegador:<br>{{ $url }}</p>

<p>Cordialmente,<br>{{ $company->legal_name }}@if ($company->phone)<br>Tel: {{ $company->phone }}@endif @if ($company->email)<br>{{ $company->email }}@endif</p>
