<?php

use App\Enums\MailAudience;
use App\Enums\MailNotification;
use App\Livewire\Concerns\Notifies;
use App\Support\MailPreferences;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mi cuenta → Notificaciones (decisiones del 2026-12-09): cada usuario enciende o apaga, con un interruptor, los
 * avisos por correo que le pueden llegar según sus perfiles (App\Support\MailPreferences). Cada cambio se guarda al
 * instante. La campana recibe siempre todos los avisos; los obligatorios se muestran encendidos y bloqueados.
 */
new #[Layout('layouts.app')] #[Title('Notificaciones por correo')] class extends Component {
    use Notifies;

    /** @var array<string, bool> Estado de cada interruptor: clave de MailNotification => encendido. */
    public array $enabled = [];

    /**
     * Carga el estado inicial de los interruptores. No requiere permiso de Spatie: cada usuario autenticado
     * administra solo sus propias preferencias (Auth::user()), y solo ve los avisos de sus perfiles.
     */
    public function mount(): void
    {
        $this->loadPreferences();
    }

    /**
     * Reconstruye $enabled desde la base: por cada aviso visible, true si el usuario lo quiere por correo.
     * MailPreferences::wants() da true por defecto (null en users.mail_opt_outs = todo activo) y siempre true en
     * los obligatorios. Ej.: opt-outs = ['requisition_review_result'] → ese aviso queda en false y el resto en true.
     */
    private function loadPreferences(): void
    {
        $user = Auth::user();
        $this->enabled = [];

        foreach ($this->groups as $group) {
            foreach ($group['notifications'] as $notification) {
                $this->enabled[$notification->value] = MailPreferences::wants($user, $notification);
            }
        }
    }

    /**
     * Avisos visibles para el usuario, agrupados por perfil.
     *
     * @return array<string, array{audience: MailAudience, notifications: list<MailNotification>}>
     */
    #[Computed]
    public function groups(): array
    {
        return MailPreferences::visibleTo(Auth::user());
    }

    /**
     * Guarda el interruptor apenas cambia (hook de Livewire para "enabled.{clave}"; $key es la clave del aviso).
     * MailPreferences::set() rechaza con ValidationException una clave inexistente, un aviso fuera de los perfiles
     * del usuario o apagar uno obligatorio; en ese caso se recargan los valores guardados (el interruptor regresa)
     * y se muestra el primer mensaje de error. Solo afecta el correo: la campana sigue recibiendo el aviso.
     */
    public function updatedEnabled(mixed $value, string $key): void
    {
        try {
            MailPreferences::set(Auth::user(), $key, (bool) $value);
        } catch (ValidationException $e) {
            $this->loadPreferences();
            $this->toastError(collect($e->errors())->flatten()->first() ?? 'No se pudo guardar la preferencia.');

            return;
        }

        $notification = MailNotification::from($key);
        $this->toastSuccess(($value ? 'Activaste' : 'Desactivaste').' el correo de «'.$notification->label().'».');
    }

    /**
     * Vuelve a encender todos los avisos (valor por defecto): MailPreferences::reset() deja users.mail_opt_outs
     * en null. No reenvía correos anteriores; los avisos llegan desde este momento.
     */
    public function enableAll(): void
    {
        MailPreferences::reset(Auth::user());
        $this->loadPreferences();
        $this->toastSuccess('Todos los avisos por correo quedaron activos.');
    }
}; ?>

<section class="w-100">
    <x-pages::settings.layout heading="Notificaciones por correo"
                              subheading="Elige qué avisos quieres recibir también en tu correo. Solo aparecen los que te pueden llegar según tu trabajo.">
        <div class="w-100" id="mail-notifications">
            <div class="alert alert-info d-flex gap-2 py-2 small" role="note">
                <i class="bi bi-bell" aria-hidden="true"></i>
                <span>
                    Los avisos siempre llegan a la <strong>campana</strong> de la barra superior: aquí solo eliges si además te llegan por correo.
                    Al activar de nuevo un aviso, el correo vuelve a llegar desde ese momento.
                </span>
            </div>

            @if ($this->groups === [])
                <p class="text-body-secondary mb-0" id="mail-notifications-empty">No tienes avisos por correo que puedas configurar.</p>
            @else
                @foreach ($this->groups as $key => $group)
                    <div class="card border mb-3 mail-notifications-group" wire:key="mail-group-{{ $key }}" id="mail-group-{{ $key }}">
                        <div class="card-header py-2 d-flex align-items-center gap-2">
                            <i class="bi {{ $group['audience']->icon() }}" aria-hidden="true"></i>
                            <h6 class="mb-0">{{ $group['audience']->label() }}</h6>
                        </div>
                        <ul class="list-group list-group-flush">
                            @foreach ($group['notifications'] as $notification)
                                @php $id = 'mail-'.$notification->value; @endphp
                                <li class="list-group-item d-flex align-items-center gap-3 mail-notification-item" wire:key="{{ $id }}">
                                    <div class="flex-grow-1">
                                        <label class="fw-semibold d-block mb-0" for="{{ $id }}">{{ $notification->label() }}</label>
                                        <small class="text-body-secondary">{{ $notification->description() }}</small>
                                    </div>
                                    @if ($notification->isMandatory())
                                        <x-tooltip :text="'Obligatorio: '.$notification->mandatoryReason()" wide>
                                            <span class="badge text-bg-secondary"><i class="bi bi-lock-fill" aria-hidden="true"></i> Obligatorio</span>
                                        </x-tooltip>
                                        <div class="form-check form-switch mail-switch mb-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}" checked disabled
                                                   aria-describedby="{{ $id }}-reason">
                                            <span class="visually-hidden" id="{{ $id }}-reason">{{ $notification->mandatoryReason() }}</span>
                                        </div>
                                    @else
                                        <div class="form-check form-switch mail-switch mb-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}"
                                                   wire:model.live="enabled.{{ $notification->value }}">
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach

                <div class="form-actions">
                    <button type="button" class="btn btn-light" wire:click="enableAll" id="mail-notifications-enable-all"
                            wire:loading.attr="disabled" wire:target="enableAll">
                        <i class="bi bi-envelope-check" aria-hidden="true"></i> Activar todos
                    </button>
                </div>
            @endif
        </div>
    </x-pages::settings.layout>
</section>
