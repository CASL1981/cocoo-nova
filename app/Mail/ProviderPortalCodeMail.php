<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ProviderFormInvitation;
use App\Settings\CompanySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo con el código de 6 dígitos que confirma la identidad del proveedor en el enlace de actualización del
 * FO-300-01 (para entrar y para firmar). Lo envía ProviderFormInvitations::sendCode(); el código no se guarda en claro.
 */
final class ProviderPortalCodeMail extends Mailable
{
    public function __construct(public readonly ProviderFormInvitation $invitation, private readonly string $code) {}

    /** Asunto: "Código de verificación {código} · {razón social}" (el código en el asunto facilita copiarlo). */
    public function envelope(): Envelope
    {
        return new Envelope(subject: "Código de verificación {$this->code} · ".app(CompanySettings::class)->legal_name);
    }

    /** Cuerpo (vista mail.provider-portal-code) con el código y sus minutos de vigencia. */
    public function content(): Content
    {
        return new Content(view: 'mail.provider-portal-code', with: [
            'code' => $this->code,
            'minutes' => ProviderFormInvitation::CODE_MINUTES,
            'company' => app(CompanySettings::class),
        ]);
    }
}
