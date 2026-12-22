<?php

declare(strict_types=1);

namespace Modules\Sales\App\Mail;

use App\Settings\CompanySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Models\CustomerFormInvitation;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Correo con el enlace para que el cliente actualice (o diligencie por primera vez) y firme su formato de vinculación
 * sin usuario (fase 3, 2026-12-22). Lo envía CustomerFormInvitations::invite() de inmediato. El token viaja solo en
 * este correo: en la base queda su huella.
 */
final class CustomerFormInvitationMail extends Mailable
{
    /**
     * @param  CustomerFormInvitation  $invitation  Enlace (con la versión cargada).
     * @param  string  $token  Token en claro del enlace (solo para armar la URL del correo).
     */
    public function __construct(public readonly CustomerFormInvitation $invitation, private readonly string $token) {}

    /** Dirección del enlace con el token (página pública customer-portal.show). */
    public function url(): string
    {
        return route('customer-portal.show', ['token' => $this->token]);
    }

    /** Asunto: "Actualización de datos de cliente · {razón social}" o "Vinculación como cliente · {razón social}". */
    public function envelope(): Envelope
    {
        $subject = $this->isLinkage() ? 'Vinculación como cliente · ' : 'Actualización de datos de cliente · ';

        return new Envelope(subject: $subject.app(CompanySettings::class)->legal_name);
    }

    /** La versión es el primer formato del cliente (Vinculación), no una actualización. */
    public function isLinkage(): bool
    {
        return $this->invitation->version->request_type === CustomerRequestType::Linkage;
    }

    /** Cuerpo (vista sales::mail.customer-form-invitation) con la URL del enlace, su vencimiento y los Datos de la empresa. */
    public function content(): Content
    {
        return new Content(view: 'sales::mail.customer-form-invitation', with: [
            'url' => $this->url(),
            'customerName' => $this->invitation->version->name,
            'formCode' => CustomerVersion::form($this->invitation->version->person_type)['code'],
            'expiresAt' => $this->invitation->expires_at,
            'company' => app(CompanySettings::class),
            'isLinkage' => $this->isLinkage(),
        ]);
    }
}
