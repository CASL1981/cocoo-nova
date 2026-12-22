{{-- Correo con el código de verificación del enlace del cliente (CustomerPortalCodeMail). --}}
<p>Su código de verificación es:</p>

<p style="font-size:28px;font-weight:bold;letter-spacing:6px;">{{ $code }}</p>

<p>Vence en {{ $minutes }} minutos. Si usted no lo solicitó, ignore este correo: sin el código nadie puede ver ni firmar el formato.</p>

<p>Cordialmente,<br>{{ $company->legal_name }}</p>
