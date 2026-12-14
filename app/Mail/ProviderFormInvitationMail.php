<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ProviderFormInvitation;
use App\Settings\CompanySettings;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo con el enlace para que el proveedor actualice y firme el FO-300-01 sin usuario (2026-12-11). Lo envía
 * ProviderFormInvitations::invite() de inmediato. El token viaja solo en este correo: en la base queda su huella.
 */
final class ProviderFormInvitationMail extends Mailable
{
    /**
     * @param  ProviderFormInvitation  $invitation  Enlace (con la versión cargada).
     * @param  string  $token  Token en claro del enlace (solo para armar la URL del correo).
     */
    public function __construct(public readonly ProviderFormInvitation $invitation, private readonly string $token) {}

    /** Dirección del enlace con el token (página pública provider-portal.show). */
    public function url(): string
    {
        return route('provider-portal.show', ['token' => $this->token]);
    }

    /** Asunto: "Actualización del FO-300-01 · {razón social de la empresa}". */
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Actualización del FO-300-01 · '.app(CompanySettings::class)->legal_name);
    }

    /** Cuerpo (vista mail.provider-form-invitation) con la URL del enlace, su vencimiento y los Datos de la empresa. */
    public function content(): Content
    {
        return new Content(view: 'mail.provider-form-invitation', with: [
            'url' => $this->url(),
            'providerName' => $this->invitation->version->name,
            'expiresAt' => $this->invitation->expires_at,
            'company' => app(CompanySettings::class),
        ]);
    }
}
