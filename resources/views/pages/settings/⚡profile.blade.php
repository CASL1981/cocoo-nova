<?php

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\Storage;
use Livewire\WithFileUploads;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use App\Models\ServicePoint;
use Illuminate\Validation\Rule;

/**
 * Mi cuenta → Perfil (ruta profile.edit, solo middleware 'auth'): cada usuario edita sus propios datos
 * (nombre, correo y foto) y su preferencia de sede para los pendientes de farmacia. No usa permisos de
 * Spatie: todas las acciones recaen sobre Auth::user(), nunca sobre otro usuario.
 */
new #[Layout('layouts.app')] #[Title('Configuración del perfil')] class extends Component {

    use ProfileValidationRules;
    use WithFileUploads;

    // Foto nueva subida temporalmente por Livewire; null = no ha elegido archivo.
    public ?TemporaryUploadedFile $photo = null;

    // Nombre editable (se carga en mount()). El correo solo se muestra: identifica al usuario (inicio de
    // sesión, avisos, historial de requisiciones) y solo lo cambia un administrador en Usuarios (2026-12-10).
    public string $name = '';

    #[Locked]
    public string $email = '';

    // Sede preferida para visualizar pendientes de farmacia; vacío = todas las sedes. Se maneja como texto
    // porque el select envía cadenas; users.pending_service_point_id null se convierte en ''. Es preferencia
    // de visualización (scope Pending::visibleTo()), no una restricción de seguridad.
    public string $pendingServicePointId = '';


    /**
     * Carga en el formulario los datos actuales del usuario autenticado.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->pendingServicePointId = (string) Auth::user()->pending_service_point_id;
    }

    /**
     * Guarda la preferencia de visualización de pendientes de farmacia.
     * Acepta vacío (todas las sedes) o el id de una sede no eliminada; '' se guarda como null.
     * 'pending-preference-updated' muestra la confirmación en la vista.
     */
    public function updatePendingPreference(): void
    {
        $validated = $this->validate([
            'pendingServicePointId' => ['nullable', 'integer', Rule::exists(ServicePoint::class, 'id')->whereNull('deleted_at')],
        ], attributes: ['pendingServicePointId' => 'sede de pendientes']);

        Auth::user()->update([
            'pending_service_point_id' => $validated['pendingServicePointId'] ?: null,
        ]);

        $this->dispatch('pending-preference-updated');
    }

    /**
     * Sedes disponibles como "código - nombre", ordenadas por código (texto). Ej.: [1 => '1 - Oficina Principal'].
     * Incluye sedes inactivas; las eliminadas quedan fuera por SoftDeletes.
     */
    #[Computed]
    public function servicePointOptions(): array
    {
        return ServicePoint::query()->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (ServicePoint $point) => [$point->id => "{$point->code} - {$point->name}"])
            ->all();
    }

    /**
     * Actualiza el nombre del usuario autenticado (obligatorio, hasta 255 caracteres; ProfileValidationRules).
     * El correo no se cambia aquí (decisión del 2026-12-10): lo administra Usuarios.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate(['name' => $this->nameRules()]);

        $user->update(['name' => $validated['name']]);

        // Comentario de usuario actualizado, se puede usar un toast para notificar al usuario
        //
    }

    /**
     * Reemplaza la foto de perfil del usuario autenticado.
     * Acepta imágenes jpg, jpeg, png o webp de máximo 2048 KB (2 MB). La nueva se guarda en el disco public
     * (carpeta profile-photos) y, solo después de actualizar el usuario, se borra el archivo anterior para no
     * dejar huérfanos. Al final limpia el archivo temporal.
     */
    public function updateProfilePhoto(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp','max:2048',],
        ]);

        $user = Auth::user();

        $oldPhoto = $user->profile_photo_path;

        $newPhoto = $this->photo->store('profile-photos', 'public');

        $user->update([
            'profile_photo_path' => $newPhoto,
        ]);

        if ($oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        $this->reset('photo');
    }

    /**
     * Reenvía el enlace de verificación de correo al usuario autenticado.
     * Si ya está verificado no envía nada y lo redirige a la página pretendida (por defecto, Inicio).
     * El mensaje flash 'verification-link-sent' muestra el aviso "enlace enviado" en la vista.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    /** True si el modelo User exige verificar el correo (MustVerifyEmail) y este aún no está verificado. */
    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && !Auth::user()->hasVerifiedEmail();
    }

    /**
     * True si se puede mostrar la opción de eliminar la cuenta: cuando User no exige verificación de correo o,
     * si la exige, cuando el correo ya está verificado. (instanceof tiene mayor precedencia que "!".)
     */
    #[Computed]
    public function showDeleteUser(): bool
    {
        return !Auth::user() instanceof MustVerifyEmail || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-100">

    <h4 class="visually-hidden">
        {{ __('Profile settings') }}
    </h4>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Actualiza tu foto, tu nombre y tus preferencias')">

        {{-- Formulario de actualización de la foto del perfil --}}
        <x-forms.section title="Foto de perfil" icon="bi-camera" class="mb-4">
            <div class="col-12 d-flex flex-wrap align-items-center gap-4">

                @if ($photo)
                    <img src="{{ $photo->temporaryUrl() }}"
                        class="rounded-circle"
                        style="width:100px;height:100px;object-fit:cover;">
                @elseif (Auth::user()->profile_photo_path)
                    <img src="{{ Storage::disk('public')->url(Auth::user()->profile_photo_path) }}"
                        class="rounded-circle"
                        style="width:100px;height:100px;object-fit:cover;">
                @else
                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center"
                        style="width:100px;height:100px;font-size:2rem;">
                        {{ Auth::user()->initials() }}
                    </div>
                @endif

                <div class="flex-grow-1" style="max-width: 28rem;">
                    <x-forms.field id="photo" name="photo" hint="Formatos JPG, PNG o WEBP.">
                        <input id="photo" type="file"
                            wire:model="photo"
                            @class(['form-control', 'is-invalid' => $errors->has('photo')])
                            accept=".jpg,.jpeg,.png,.webp" aria-label="Foto de perfil">
                    </x-forms.field>

                    <button type="button"
                            wire:click="updateProfilePhoto"
                            wire:loading.attr="disabled" wire:target="updateProfilePhoto,photo"
                            class="btn btn-primary app-modal-submit mt-3">
                        <i class="bi bi-upload" wire:loading.remove wire:target="updateProfilePhoto" aria-hidden="true"></i>
                        <span class="spinner-border spinner-border-sm" wire:loading wire:target="updateProfilePhoto" aria-hidden="true"></span>
                        Actualizar foto
                    </button>
                </div>

            </div>
        </x-forms.section>
        {{-- End Formulario de actualización de la foto del perfil --}}

        <form wire:submit="updateProfileInformation" class="w-100 my-4">
          <x-forms.section title="Datos de la cuenta" icon="bi-person">

            {{-- Nombre --}}
            <div class="col-md-6">
                <x-forms.input name="name" :label="__('Name')" required autofocus autocomplete="name" />
            </div>

            {{-- Correo electrónico --}}
            <div class="col-md-6">
                <x-forms.input name="email" type="email" :label="__('Email')" readonly
                               hint="Lo cambia un administrador en Usuarios." />


                {{-- Correo no verificado --}}
                @if ($this->hasUnverifiedEmail)

                    <div class="mt-3">

                        <p class="text-muted mb-2">
                            {{ __('Your email address is unverified.') }}
                        </p>

                        <a href="#" class="text-primary text-decoration-none small"
                            wire:click.prevent="resendVerificationNotification">
                            {{ __('Click here to re-send the verification email.') }}
                        </a>

                        {{-- Mensaje de confirmación --}}
                        @if (session('status') === 'verification-link-sent')
                            <div class="alert alert-success mt-3 mb-0" role="alert">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </div>
                        @endif

                    </div>

                @endif

            </div>


          </x-forms.section>

            {{-- Botón guardar --}}
            <div class="form-actions mt-3">
                <button type="submit" class="btn btn-primary app-modal-submit" data-test="update-profile-button"
                        wire:loading.attr="disabled" wire:target="updateProfileInformation">
                    <i class="bi bi-check2" wire:loading.remove wire:target="updateProfileInformation" aria-hidden="true"></i>
                    <span class="spinner-border spinner-border-sm" wire:loading wire:target="updateProfileInformation" aria-hidden="true"></span>
                    {{ __('Save') }}
                </button>
            </div>

        </form>

        {{-- Preferencia de visualización de pendientes de farmacia --}}
        <form wire:submit="updatePendingPreference" class="w-100 my-4">
            <x-forms.section title="Preferencias de farmacia" icon="bi-sliders">
                <div class="col-md-6">
                    <x-forms.select name="pendingServicePointId" id="pending-service-point" label="Sede para visualizar pendientes"
                                    :options="$this->servicePointOptions" placeholder="Todas las sedes"
                                    hint="Si eliges una sede, el listado de pendientes solo mostrará los de ese destino." />
                </div>
            </x-forms.section>

            <div class="form-actions mt-3">
                <button type="submit" class="btn btn-primary app-modal-submit" wire:loading.attr="disabled" wire:target="updatePendingPreference">
                    <i class="bi bi-check2" wire:loading.remove wire:target="updatePendingPreference" aria-hidden="true"></i>
                    <span class="spinner-border spinner-border-sm" wire:loading wire:target="updatePendingPreference" aria-hidden="true"></span>
                    Guardar preferencia
                </button>
                <span x-data="{ saved: false }" x-on:pending-preference-updated.window="saved = true; setTimeout(() => saved = false, 2000)"
                      x-show="saved" x-cloak class="text-success small">Preferencia guardada</span>
            </div>
        </form>

    </x-pages::settings.layout>

</section>
