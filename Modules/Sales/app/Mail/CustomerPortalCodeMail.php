<?php

declare(strict_types=1);

namespace Modules\Sales\App\Mail;

use App\Settings\CompanySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Sales\App\Models\CustomerFormInvitation;

/**
 * Correo con el código de 6 dígitos que confirma la identidad del cliente en su enlace (para entrar y para firmar).
 * Lo envía CustomerFormInvitations::sendCode(); el código no se guarda en claro.
 */
final class CustomerPortalCodeMail extends Mailable
{
    public function __construct(public readonly CustomerFormInvitation $invitation, private readonly string $code) {}

    /** Asunto: "Código de verificación {código} · {razón social}" (el código en el asunto facilita copiarlo). */
    public function envelope(): Envelope
    {
        return new Envelope(subject: "Código de verificación {$this->code} · ".app(CompanySettings::class)->legal_name);
    }

    /** Cuerpo (vista sales::mail.customer-portal-code) con el código y sus minutos de vigencia. */
    public function content(): Content
    {
        return new Content(view: 'sales::mail.customer-portal-code', with: [
            'code' => $this->code,
            'minutes' => CustomerFormInvitation::CODE_MINUTES,
            'company' => app(CompanySettings::class),
        ]);
    }
}
