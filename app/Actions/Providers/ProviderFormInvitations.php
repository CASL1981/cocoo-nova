<?php

declare(strict_types=1);

namespace App\Actions\Providers;

use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\MailNotification;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\SignatureStep;
use App\Mail\ProviderFormInvitationMail;
use App\Mail\ProviderPortalCodeMail;
use App\Models\ProviderFormInvitation;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\Notifier;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Punto único del enlace del proveedor para la actualización anual del FO-300-01 (decisiones del 2026-12-11).
 *
 * Flujo: invite() abre la actualización si hace falta y envía el enlace → el proveedor pide el código
 * (sendCode) y lo confirma (verifyCode) → diligencia el Borrador → sign() pide un código nuevo, valida lo que
 * depende del proveedor y registra su firma con los datos del representante legal (jurídica) o de la persona
 * (natural). La versión sigue en Borrador: el usuario interno la revisa y la envía a verificación con su firma.
 *
 * Los correos salen de inmediato (sin colas: el hosting no tiene procesos en segundo plano).
 */
final class ProviderFormInvitations
{
    public function __construct(
        private readonly ProviderWorkflow $workflow,
        private readonly RecordElectronicSignature $signatures,
    ) {}

    /**
     * Envía (o reenvía) el enlace al correo indicado.
     *
     * Sin versión en trámite abre la actualización (ProviderWorkflow::startUpdate: copia la vigente, o el último formato
     * si está vencido o es histórico, sin cifras financieras ni firmas; sin ningún formato, el primero desde los datos
     * básicos, si Provider::canReceiveFormLink lo permite). Con versión en trámite exige que esté en Borrador. Anula los enlaces
     * anteriores de la versión que no se firmaron. El correo se envía dentro de la transacción: si falla, no queda
     * ni el enlace ni la actualización abierta.
     *
     * @throws ValidationException (clave "email" o "version") si el correo no es válido, el proveedor no puede recibir
     *                             el enlace (canReceiveFormLink), la versión en trámite no está en Borrador o el envío falla
     */
    public function invite(ProviderLinkage $linkage, ?string $email, User $actor): ProviderFormInvitation
    {
        $email = mb_strtolower(trim((string) $email));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Escribe un correo válido del proveedor.']);
        }

        return DB::transaction(function () use ($linkage, $email, $actor): ProviderFormInvitation {
            $provider = $linkage->provider;

            // Sin formato aprobado solo si Datos de la empresa lo permite (2026-12-18).
            if (! $provider->canReceiveFormLink()) {
                throw ValidationException::withMessages(['version' => 'El enlace es solo para actualizar un FO-300-01 ya aprobado: el primer formato de un proveedor nuevo o básico lo diligencia el usuario interno.']);
            }

            // El proveedor no puede elegir el segmento comercial (dato interno): debe estar antes de enviarle el enlace.
            $commercialWithoutSegment = $provider->linkages()->where('scope', ProviderScope::Commercial)
                ->where('status', '!=', ProviderLinkageStatus::Rejected)->whereNull('commercial_segment')->exists();

            if ($commercialWithoutSegment) {
                throw ValidationException::withMessages(['version' => 'Selecciona el segmento comercial en Condiciones antes de enviar el enlace.']);
            }

            $version = $provider->openVersion()->first() ?? $this->workflow->startUpdate($provider);

            if ($version->status !== ProviderVersionStatus::Draft) {
                throw ValidationException::withMessages(['version' => 'El enlace solo se envía con el FO-300-01 en Borrador: la versión ya está en revisión.']);
            }

            // Un reenvío reemplaza al enlace anterior: solo puede servir uno a la vez.
            $version->invitations()->whereNull('completed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $token = Str::random(64);
            $invitation = $version->invitations()->create([
                'provider_linkage_id' => $linkage->id,
                'email' => $email,
                'token_hash' => ProviderFormInvitation::hashToken($token),
                'expires_at' => now()->addDays(ProviderFormInvitation::VALIDITY_DAYS),
                'sent_by' => $actor->id,
            ]);

            $this->mail($email, new ProviderFormInvitationMail($invitation->setRelation('version', $version), $token), 'email');

            return $invitation;
        });
    }

    /** Anula el enlace (deja de funcionar de inmediato). Uno firmado ya no se anula. */
    public function revoke(ProviderFormInvitation $invitation): void
    {
        if ($invitation->completed_at !== null) {
            throw ValidationException::withMessages(['invitation' => 'El proveedor ya firmó: el enlace no se puede anular.']);
        }

        $invitation->update(['revoked_at' => $invitation->revoked_at ?? now()]);
    }

    /**
     * Genera y envía al correo del enlace un código de 6 dígitos (vale CODE_MINUTES minutos). Reemplaza el código
     * anterior y reinicia los intentos. Máximo CODES_PER_HOUR códigos por hora y enlace.
     *
     * @throws ValidationException (clave "code") si el enlace ya no sirve, se superó el límite o el envío falla
     */
    public function sendCode(ProviderFormInvitation $invitation): void
    {
        $this->ensureUsable($invitation);

        $key = "provider-portal-codes:{$invitation->id}";

        if (RateLimiter::tooManyAttempts($key, ProviderFormInvitation::CODES_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages(['code' => "Ya pediste varios códigos. Intenta de nuevo en {$minutes} minuto(s)."]);
        }

        RateLimiter::hit($key, 3600);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $invitation->update([
            'code_hash' => Hash::make($code),
            'code_expires_at' => now()->addMinutes(ProviderFormInvitation::CODE_MINUTES),
            'code_attempts' => 0,
        ]);

        $this->mail($invitation->email, new ProviderPortalCodeMail($invitation, $code), 'code');
    }

    /**
     * Confirma el código digitado. Bien: lo consume (no se reutiliza) y registra la primera apertura. Mal: suma un
     * intento; agotados los CODE_ATTEMPTS, el código se descarta y hay que pedir otro.
     *
     * @throws ValidationException (clave "code") con el motivo
     */
    public function verifyCode(ProviderFormInvitation $invitation, string $code): void
    {
        $this->ensureUsable($invitation);
        $code = preg_replace('/\D/', '', $code) ?? '';

        if ($invitation->code_hash === null || $invitation->code_expires_at?->isPast()) {
            throw ValidationException::withMessages(['code' => 'El código venció o no se ha pedido. Pide uno nuevo.']);
        }

        if (! Hash::check($code, $invitation->code_hash)) {
            $attempts = $invitation->code_attempts + 1;
            $exhausted = $attempts >= ProviderFormInvitation::CODE_ATTEMPTS;
            $invitation->update(['code_attempts' => $attempts, 'code_hash' => $exhausted ? null : $invitation->code_hash]);

            throw ValidationException::withMessages(['code' => $exhausted
                ? 'Agotaste los intentos de este código. Pide uno nuevo.'
                : 'El código no es correcto. Te quedan '.(ProviderFormInvitation::CODE_ATTEMPTS - $attempts).' intento(s).']);
        }

        $invitation->update(['code_hash' => null, 'code_expires_at' => null, 'code_attempts' => 0, 'opened_at' => $invitation->opened_at ?? now()]);
    }

    /**
     * Firma y envía el formato: confirma el código de firma (verifyCode), exige lo que depende del proveedor
     * (ProviderWorkflow::ensureProviderDataComplete) y registra la firma electrónica del paso "Firma del proveedor"
     * con nombre e identificación del representante legal (jurídica) o de la persona (natural). Marca el enlace
     * como firmado (deja de funcionar) con IP y navegador, y avisa por campana y correo a quien envió el enlace.
     *
     * @throws ValidationException si el código no es válido o falta algún dato
     */
    public function sign(ProviderFormInvitation $invitation, string $code): void
    {
        // El código se confirma fuera de la transacción: un código errado debe sumar el intento (dentro, el error
        // desharía el conteo y permitiría intentos sin límite).
        $this->verifyCode($invitation->refresh(), $code);

        DB::transaction(function () use ($invitation): void {
            $invitation = ProviderFormInvitation::query()->with('version.provider')->lockForUpdate()->findOrFail($invitation->id);
            $this->ensureUsable($invitation);

            $version = $invitation->version;
            ProviderWorkflow::ensureProviderDataComplete($version);
            [$name, $identification, $position] = self::signer($version);

            if (blank($name) || blank($identification)) {
                throw ValidationException::withMessages(['version' => $version->isNatural()
                    ? 'Diligencia tu nombre e identificación antes de firmar.'
                    : 'Diligencia el nombre y la identificación del representante legal antes de firmar.']);
            }

            $this->signatures->executeForPerson($version, SignatureStep::ProviderSignature, $name, $identification, $position);
            $invitation->update([
                'completed_at' => now(),
                'completed_ip' => request()->ip(),
                'completed_user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
            ]);
        });

        $invitation->refresh()->load('sender', 'linkage', 'version.provider');

        if ($invitation->sender !== null) {
            Notifier::send([$invitation->sender], new SystemNotice(
                title: 'FO-300-01 diligenciado por el proveedor',
                message: "{$invitation->version->provider->name} diligenció y firmó la actualización del FO-300-01. Revísala y envíala a verificación.",
                url: route($invitation->linkage->scope->module().'.show', ['linkage' => $invitation->provider_linkage_id]),
                icon: 'bi-pen',
                mail: MailNotification::ProviderFormSigned,
            ));
        }
    }

    /**
     * Firmante del formato: [nombre, identificación, cargo]. Jurídica: el representante legal (cargo
     * "Representante legal"); natural: la persona, sin cargo.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    public static function signer(ProviderVersion $version): array
    {
        return $version->isNatural()
            ? [$version->name, $version->identification, null]
            : [$version->legal_representative_name, $version->legal_representative_identification, 'Representante legal'];
    }

    /** Lanza ValidationException si el enlace ya no sirve (firmado, anulado, vencido o la versión salió de Borrador). */
    private function ensureUsable(ProviderFormInvitation $invitation): void
    {
        if (! $invitation->isUsable()) {
            throw ValidationException::withMessages(['code' => 'Este enlace ya no está disponible. Solicita uno nuevo a la empresa.']);
        }
    }

    /** Envía un correo; si falla, lo reporta al log y lanza un error de negocio en la clave indicada. */
    private function mail(string $email, Mailable $mailable, string $errorKey): void
    {
        try {
            Mail::to($email)->send($mailable);
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages([$errorKey => 'No se pudo enviar el correo. Revisa la dirección o intenta más tarde.']);
        }
    }
}
