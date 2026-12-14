<?php

declare(strict_types=1);

namespace App\Livewire\Providers;

use App\Actions\Providers\ProviderFormInvitations;
use App\Actions\Providers\ProviderWorkflow;
use App\Actions\Providers\SaveProviderVersion;
use App\Livewire\Concerns\EditsProviderVersionLines;
use App\Livewire\Concerns\Notifies;
use App\Livewire\Concerns\ProvidesProviderFormOptions;
use App\Livewire\Forms\ProviderForm;
use App\Models\CharacteristicOption;
use App\Models\ProviderFormInvitation;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Página pública del proveedor para diligenciar y firmar la actualización anual del FO-300-01 sin usuario de la
 * aplicación (decisiones del 2026-12-11). La extiende la página SFC pages::provider-portal (ruta provider-portal.show).
 *
 * Pasos: 1) abre el enlace del correo (token secreto; se guarda en la sesión que lo presentó); 2) pide y digita el
 * código de 6 dígitos que llega al mismo correo; 3) diligencia el formulario y las líneas (mismas vistas del
 * modal y del detalle internos); 4) "Firmar y enviar": guarda, valida, envía un código nuevo y con él registra la
 * firma. La versión sigue en Borrador para la revisión interna.
 *
 * Seguridad: solo da acceso a la versión del enlace; cada acción exige la sesión verificada con el código y un
 * enlace vigente (no firmado, no anulado, no vencido y con la versión en Borrador). Nada de los datos internos
 * (vinculaciones, criterios, firmas internas) se muestra.
 *
 * @property-read ProviderFormInvitation|null $invitation
 * @property-read bool $verified
 * @property-read ProviderVersion|null $version
 */
abstract class ProviderPortal extends Component
{
    use EditsProviderVersionLines, Notifies, ProvidesProviderFormOptions, WithFileUploads;

    // Enlace resuelto por el token de la URL (null = token no válido). Bloqueado: el cliente no lo cambia.
    #[Locked]
    public ?int $invitationId = null;

    public ProviderForm $form;

    // Código de 6 dígitos para entrar y para firmar.
    public string $code = '';

    public string $signatureCode = '';

    // Ya se envió el código de entrada (muestra el campo para digitarlo).
    public bool $codeSent = false;

    // Modal de la firma (código de firma).
    public bool $showSignature = false;

    // El proveedor firmó en esta visita: muestra el agradecimiento.
    public bool $signed = false;

    /**
     * Resuelve el enlace por la huella del token y deja constancia en la sesión de que esta sesión presentó el
     * token (sin ella no se piden códigos). Si la sesión ya confirmó el código, carga el formulario.
     */
    public function mount(string $token): void
    {
        $invitation = ProviderFormInvitation::findByToken($token);

        if ($invitation === null) {
            return;
        }

        $this->invitationId = $invitation->id;
        session()->put($this->sessionKey('token'), true);

        if ($this->verified) {
            $this->loadForm();
        }
    }

    /** Enlace con su versión y proveedor (null si el token no era válido). */
    #[Computed]
    public function invitation(): ?ProviderFormInvitation
    {
        return $this->invitationId === null ? null
            : ProviderFormInvitation::query()->with('version.provider')->find($this->invitationId);
    }

    /** La sesión confirmó el código y el enlace sigue vigente. */
    #[Computed]
    public function verified(): bool
    {
        return $this->invitation?->isUsable() === true && session()->get($this->sessionKey('verified')) === true;
    }

    /** Versión que diligencia el proveedor, con lo que pintan el formulario y las líneas. */
    #[Computed]
    public function version(): ?ProviderVersion
    {
        return $this->invitation?->version->load(['contacts', 'shareholders', 'pepRelatives', 'documents', 'economicActivity', 'employerEconomicActivity', 'provider']);
    }

    /**
     * Listas de las líneas: parentesco (familiares PEP) y tipo de anexo, solo opciones activas.
     *
     * @return array<string, array<string, string>>
     */
    #[Computed]
    public function lineOptions(): array
    {
        return [
            'relationship' => CharacteristicOption::forCharacteristicCode(ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE)->all(),
            'document_type' => CharacteristicOption::forCharacteristicCode(ProviderVersionDocument::TYPE_CHARACTERISTIC_CODE)->all(),
        ];
    }

    /** Paso 2: envía el código de entrada al correo del enlace (máximo 3 por hora). */
    public function requestCode(ProviderFormInvitations $invitations): void
    {
        $invitation = $this->presentedInvitation();

        try {
            $invitations->sendCode($invitation);
        } catch (ValidationException $exception) {
            $this->addError('code', collect($exception->errors())->flatten()->first());

            return;
        }

        $this->codeSent = true;
        $this->resetErrorBag('code');
        $this->toastSuccess('Te enviamos un código a '.$invitation->maskedEmail());
    }

    /** Confirma el código de entrada: marca la sesión como verificada y carga el formulario. */
    public function confirmCode(ProviderFormInvitations $invitations): void
    {
        $invitation = $this->presentedInvitation();

        try {
            $invitations->verifyCode($invitation, $this->code);
        } catch (ValidationException $exception) {
            $this->addError('code', collect($exception->errors())->flatten()->first());

            return;
        }

        session()->put($this->sessionKey('verified'), true);
        $this->reset('code', 'codeSent');
        $this->resetErrorBag();
        unset($this->invitation, $this->verified, $this->version);
        $this->loadForm();
    }

    /** Guarda el Borrador (mismas reglas del formulario interno); el proveedor puede volver con el mismo enlace. */
    public function save(SaveProviderVersion $action): void
    {
        if ($this->saveForm($action)) {
            $this->toastSuccess('Cambios guardados. Puedes volver con el mismo enlace mientras no firmes.');
        }
    }

    /**
     * "Firmar y enviar": guarda, valida lo que exige el envío (declaraciones, información financiera y familiar PEP)
     * y envía el código de firma al correo; luego abre el modal para digitarlo.
     */
    public function startSigning(SaveProviderVersion $action, ProviderFormInvitations $invitations): void
    {
        if (! $this->saveForm($action)) {
            return;
        }

        try {
            ProviderWorkflow::ensureProviderDataComplete($this->linesVersion()->refresh());
            $invitations->sendCode($this->invitation);
        } catch (ValidationException $exception) {
            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        }

        $this->reset('signatureCode');
        $this->resetErrorBag('signatureCode');
        $this->showSignature = true;
    }

    /** Firma con el código de firma (ProviderFormInvitations::sign) y cierra la sesión del enlace. */
    public function confirmSignature(ProviderFormInvitations $invitations): void
    {
        $this->ensureVerified();

        try {
            $invitations->sign($this->invitation, $this->signatureCode);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            isset($errors['code']) ? $this->addError('signatureCode', $errors['code'][0]) : $this->toastError(collect($errors)->flatten()->first());

            return;
        }

        session()->forget([$this->sessionKey('verified'), $this->sessionKey('token')]);
        $this->resetErrorBag();
        $this->showSignature = false;
        $this->signed = true;
        unset($this->invitation, $this->verified, $this->version);
    }

    /** Descarga un anexo de esta versión (solo con la sesión verificada). */
    public function downloadDocument(int $documentId): StreamedResponse
    {
        $this->ensureVerified();
        $document = $this->linesVersion()->documents()->findOrFail($documentId);

        return Storage::disk(ProviderVersionDocument::DISK)->download($document->path, $document->original_name);
    }

    // ── Líneas (trait EditsProviderVersionLines) ─────────────────────────────────

    /** Modificar líneas exige la sesión verificada y el enlace vigente. */
    protected function authorizeLines(): void
    {
        $this->ensureVerified();
    }

    /** La versión del enlace (ManageProviderVersionLines exige que siga en Borrador). */
    protected function linesVersion(): ProviderVersion
    {
        return $this->invitation->version ?? throw ValidationException::withMessages(['version' => 'El enlace ya no está disponible.']);
    }

    /** Los anexos quedan cargados por el proveedor (sin usuario). */
    protected function linesUploader(): ?User
    {
        return null;
    }

    /** Recarga la versión mostrada. */
    protected function refreshLines(): void
    {
        unset($this->version);
    }

    // ── Apoyo ────────────────────────────────────────────────────────────────────

    /**
     * Valida y guarda el formulario con SaveProviderVersion en la vinculación desde la que se envió el enlace. Los
     * errores van a sus campos y se avisa con un toast. Devuelve si se guardó.
     */
    private function saveForm(SaveProviderVersion $action): bool
    {
        $this->ensureVerified();
        $invitation = $this->invitation;

        try {
            $payload = $this->form->payload();
            $scope = $invitation->linkage()->firstOrFail()->scope;
            $action->execute($payload['data'], $payload['contacts'], $scope, $invitation->version);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError(str_contains($field, '.') ? $field : "form.{$field}", $messages[0]);
            }

            $this->toastError('Revisa los campos marcados.');

            return false;
        } catch (\Throwable $e) {
            Log::error('providers.portal_save_failed', ['invitation' => $invitation->id, 'error' => $e->getMessage()]);
            $this->toastError('No se pudieron guardar los cambios. Inténtalo de nuevo.');

            return false;
        }

        unset($this->version);
        $this->form->version = $this->version;

        return true;
    }

    /** Carga la versión del enlace en el formulario y los buscadores CIIU. */
    private function loadForm(): void
    {
        $version = $this->version;

        if ($version === null) {
            return;
        }

        $this->form->setVersion($version);
        $this->fillActivitySearches($version);
    }

    /** Enlace presentado por esta sesión (token en la URL) y vigente; si no, 403. */
    private function presentedInvitation(): ProviderFormInvitation
    {
        $invitation = $this->invitation;
        abort_unless($invitation !== null && session()->get($this->sessionKey('token')) === true, 403);

        return $invitation;
    }

    /** Exige la sesión verificada con el código y el enlace vigente; si no, 403. */
    private function ensureVerified(): void
    {
        unset($this->invitation, $this->verified);
        abort_unless($this->verified, 403, 'El enlace ya no está disponible.');
    }

    /** Llave de la sesión para este enlace (ej. "provider-portal.12.verified"). */
    private function sessionKey(string $suffix): string
    {
        return "provider-portal.{$this->invitationId}.{$suffix}";
    }
}
