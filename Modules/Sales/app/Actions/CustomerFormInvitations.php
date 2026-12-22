<?php

declare(strict_types=1);

namespace Modules\Sales\App\Actions;

use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\MailNotification;
use App\Enums\SignatureStep;
use App\Enums\UserStatus;
use App\Models\Role;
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
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Mail\CustomerFormInvitationMail;
use Modules\Sales\App\Mail\CustomerPortalCodeMail;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerFormInvitation;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Punto único del enlace del cliente para diligenciar y firmar su formato de vinculación sin usuario (fase 3,
 * decisiones del 2026-12-22, mismo diseño del enlace del proveedor).
 *
 * Flujo: invite() (uno) o inviteMany() (varios desde el listado) abre el formato del año si hace falta y envía el
 * enlace → el cliente pide el código (sendCode) y lo confirma (verifyCode) → diligencia el Borrador → sign() pide un
 * código nuevo, valida lo que depende del cliente y registra su firma con los datos del representante legal
 * (jurídica) o de la persona (natural). La versión sigue en Borrador: el usuario interno la revisa, completa el
 * espacio reservado de la empresa y la envía a verificación con su firma.
 *
 * Los correos salen de inmediato (sin colas: el hosting no tiene procesos en segundo plano).
 */
final class CustomerFormInvitations
{
    public function __construct(
        private readonly CustomerWorkflow $workflow,
        private readonly RecordElectronicSignature $signatures,
    ) {}

    /**
     * Envía (o reenvía) el enlace al correo indicado.
     *
     * Sin formato en trámite abre el del año (CustomerWorkflow::startUpdate: copia del vigente o del último sin cifras
     * financieras ni firmas; sin ninguno, el primero desde los datos básicos, si Customer::canReceiveFormLink lo
     * permite). Con formato en trámite exige que esté en Borrador. Anula los enlaces anteriores de la versión que no se
     * firmaron. El correo se envía dentro de la transacción: si falla, no queda ni el enlace ni el formato abierto.
     *
     * @throws ValidationException (clave "email" o "version") si el correo no es válido, el cliente no puede recibir el
     *                             enlace, está eliminado o inactivo, el formato en trámite no está en Borrador o el envío falla
     */
    public function invite(Customer $customer, ?string $email, User $actor): CustomerFormInvitation
    {
        $email = mb_strtolower(trim((string) $email));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Escribe un correo válido del cliente.']);
        }

        return DB::transaction(function () use ($customer, $email, $actor): CustomerFormInvitation {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($customer->status === CustomerStatus::Inactive) {
                throw ValidationException::withMessages(['version' => 'El cliente está inactivo: actívalo antes de enviarle el enlace.']);
            }

            // Sin formato aprobado solo si Datos de la empresa lo permite.
            if (! $customer->canReceiveFormLink()) {
                throw ValidationException::withMessages(['version' => 'El enlace es solo para actualizar un formato ya aprobado: el primer formato de este cliente lo diligencia el usuario interno.']);
            }

            $version = $customer->openVersion()->first() ?? $this->workflow->startUpdate($customer);

            if ($version->status !== CustomerVersionStatus::Draft) {
                throw ValidationException::withMessages(['version' => 'El enlace solo se envía con el formato en Borrador: la versión ya está en revisión.']);
            }

            // Un reenvío reemplaza al enlace anterior: solo puede servir uno a la vez.
            $version->invitations()->whereNull('completed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $token = Str::random(64);
            $invitation = $version->invitations()->create([
                'email' => $email,
                'token_hash' => CustomerFormInvitation::hashToken($token),
                'expires_at' => now()->addDays(CustomerFormInvitation::VALIDITY_DAYS),
                'sent_by' => $actor->id,
            ]);

            $this->mail($email, new CustomerFormInvitationMail($invitation->setRelation('version', $version), $token), 'email');

            return $invitation;
        });
    }

    /**
     * Envío masivo desde el listado: a cada cliente, a su correo propuesto (Customer::preferredContactEmail). Cada
     * cliente se envía por separado: los que no se pueden (sin correo, ya enviado este año en revisión, etc.) se
     * informan sin detener los demás.
     *
     * @param  list<int>  $customerIds
     * @return array{sent: int, skipped: list<string>} Enviados y motivos de los omitidos ("NOMBRE: motivo").
     */
    public function inviteMany(array $customerIds, User $actor): array
    {
        $sent = 0;
        $skipped = [];

        foreach (Customer::query()->whereKey($customerIds)->orderBy('name')->get() as $customer) {
            try {
                $this->invite($customer, $customer->preferredContactEmail(), $actor);
                $sent++;
            } catch (ValidationException $exception) {
                $skipped[] = $customer->name.': '.collect($exception->errors())->flatten()->first();
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /** Anula el enlace (deja de funcionar de inmediato). Uno firmado ya no se anula. */
    public function revoke(CustomerFormInvitation $invitation): void
    {
        if ($invitation->completed_at !== null) {
            throw ValidationException::withMessages(['invitation' => 'El cliente ya firmó: el enlace no se puede anular.']);
        }

        $invitation->update(['revoked_at' => $invitation->revoked_at ?? now()]);
    }

    /**
     * Genera y envía al correo del enlace un código de 6 dígitos (vale CODE_MINUTES minutos). Reemplaza el código
     * anterior y reinicia los intentos. Máximo CODES_PER_HOUR códigos por hora y enlace.
     *
     * @throws ValidationException (clave "code") si el enlace ya no sirve, se superó el límite o el envío falla
     */
    public function sendCode(CustomerFormInvitation $invitation): void
    {
        $this->ensureUsable($invitation);

        $key = "customer-portal-codes:{$invitation->id}";

        if (RateLimiter::tooManyAttempts($key, CustomerFormInvitation::CODES_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages(['code' => "Ya pediste varios códigos. Intenta de nuevo en {$minutes} minuto(s)."]);
        }

        RateLimiter::hit($key, 3600);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $invitation->update([
            'code_hash' => Hash::make($code),
            'code_expires_at' => now()->addMinutes(CustomerFormInvitation::CODE_MINUTES),
            'code_attempts' => 0,
        ]);

        $this->mail($invitation->email, new CustomerPortalCodeMail($invitation, $code), 'code');
    }

    /**
     * Confirma el código digitado. Bien: lo consume (no se reutiliza) y registra la primera apertura. Mal: suma un
     * intento; agotados los CODE_ATTEMPTS, el código se descarta y hay que pedir otro.
     *
     * @throws ValidationException (clave "code") con el motivo
     */
    public function verifyCode(CustomerFormInvitation $invitation, string $code): void
    {
        $this->ensureUsable($invitation);
        $code = preg_replace('/\D/', '', $code) ?? '';

        if ($invitation->code_hash === null || $invitation->code_expires_at?->isPast()) {
            throw ValidationException::withMessages(['code' => 'El código venció o no se ha pedido. Pide uno nuevo.']);
        }

        if (! Hash::check($code, $invitation->code_hash)) {
            $attempts = $invitation->code_attempts + 1;
            $exhausted = $attempts >= CustomerFormInvitation::CODE_ATTEMPTS;
            $invitation->update(['code_attempts' => $attempts, 'code_hash' => $exhausted ? null : $invitation->code_hash]);

            throw ValidationException::withMessages(['code' => $exhausted
                ? 'Agotaste los intentos de este código. Pide uno nuevo.'
                : 'El código no es correcto. Te quedan '.(CustomerFormInvitation::CODE_ATTEMPTS - $attempts).' intento(s).']);
        }

        $invitation->update(['code_hash' => null, 'code_expires_at' => null, 'code_attempts' => 0, 'opened_at' => $invitation->opened_at ?? now()]);
    }

    /**
     * Firma y envía el formato: confirma el código de firma (verifyCode), exige lo que depende del cliente
     * (CustomerWorkflow::ensureCustomerDataComplete) y registra la firma electrónica del paso "Firma del cliente" con
     * nombre e identificación del representante legal (jurídica) o de la persona (natural). Marca el enlace como
     * firmado (deja de funcionar) con IP y navegador, y avisa por campana y correo al vendedor (o a los administradores) y a quien envió el enlace.
     *
     * @throws ValidationException si el código no es válido o falta algún dato
     */
    public function sign(CustomerFormInvitation $invitation, string $code): void
    {
        // El código se confirma fuera de la transacción: un código errado debe sumar el intento (dentro, el error
        // desharía el conteo y permitiría intentos sin límite).
        $this->verifyCode($invitation->refresh(), $code);

        DB::transaction(function () use ($invitation): void {
            $invitation = CustomerFormInvitation::query()->with('version.customer')->lockForUpdate()->findOrFail($invitation->id);
            $this->ensureUsable($invitation);

            $version = $invitation->version;
            CustomerWorkflow::ensureCustomerDataComplete($version);
            [$name, $identification, $position] = self::signer($version);

            if (blank($name) || blank($identification)) {
                throw ValidationException::withMessages(['version' => $version->isNatural()
                    ? 'Diligencia tu nombre e identificación antes de firmar.'
                    : 'Diligencia el nombre y la identificación del representante legal antes de firmar.']);
            }

            $this->signatures->executeForPerson($version, SignatureStep::CustomerSignature, $name, $identification, $position);
            $invitation->update([
                'completed_at' => now(),
                'completed_ip' => request()->ip(),
                'completed_user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
            ]);
        });

        $invitation->refresh()->load('sender', 'version.customer.seller');
        $recipients = self::signedNoticeRecipients($invitation);

        if ($recipients !== []) {
            Notifier::send($recipients, new SystemNotice(
                title: 'Formato diligenciado por el cliente',
                message: "{$invitation->version->name} diligenció y firmó su formato de vinculación. Revísalo, completa el espacio reservado y envíalo a verificación.",
                url: route('customers.show', ['customer' => $invitation->version->customer_id]),
                icon: 'bi-pen',
                mail: MailNotification::CustomerFormSigned,
            ));
        }
    }

    /**
     * A quién avisar que el cliente firmó (decisión del 2026-12-22): el vendedor del cliente si está activo; sin
     * vendedor, los usuarios activos con rol Administrador; y además quien envió el enlace. Sin repetidos.
     *
     * @return list<User>
     */
    public static function signedNoticeRecipients(CustomerFormInvitation $invitation): array
    {
        $seller = $invitation->version->customer->seller;
        $recipients = $seller !== null && $seller->status === UserStatus::Active
            ? collect([$seller])
            : User::query()->where('status', UserStatus::Active)->whereHas('roles', fn ($query) => $query->where('name', Role::ADMINISTRATOR))->get();

        if ($invitation->sender !== null && $invitation->sender->status === UserStatus::Active) {
            $recipients->push($invitation->sender);
        }

        return array_values($recipients->unique('id')->all());
    }

    /**
     * Firmante del formato: [nombre, identificación, cargo]. Jurídica: el representante legal (cargo "Representante
     * legal"); natural: la persona, sin cargo.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    public static function signer(CustomerVersion $version): array
    {
        return $version->isNatural()
            ? [$version->name, $version->identification, null]
            : [$version->legal_representative_name, $version->legal_representative_identification, 'Representante legal'];
    }

    /** Lanza ValidationException si el enlace ya no sirve (firmado, anulado, vencido o la versión salió de Borrador). */
    private function ensureUsable(CustomerFormInvitation $invitation): void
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
