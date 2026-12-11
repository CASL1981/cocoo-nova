<?php

use App\Support\DashboardShortcuts;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mi cuenta → Accesos directos (ruta shortcuts.edit): cada usuario elige y ordena las cajas de su pantalla de Inicio,
 * entre las pantallas del buscador de menús que su rol puede abrir (App\Support\DashboardShortcuts).
 * Pestaña propia para no alargar el perfil a medida que crece la aplicación.
 */
new #[Layout('layouts.app')] #[Title('Accesos directos')] class extends Component {

    /**
     * @var list<string> Accesos directos elegidos, en orden (claves del buscador de menús). Es una lista de
     *                   trabajo: no se persiste hasta "Guardar accesos". Como el cliente puede alterarla, la
     *                   validación real (pantallas permitidas y máximo DashboardShortcuts::MAX = 24) vive en save().
     */
    public array $shortcuts = [];

    // Pantalla elegida en el selector para agregarla a los accesos ('' = ninguna).
    public string $newShortcut = '';

    /**
     * Carga los accesos guardados. Sin permiso de Spatie: todo usuario autenticado configura los suyos.
     */
    public function mount(): void
    {
        $this->loadShortcuts();
    }

    /**
     * Accesos actuales del usuario (solo los que puede abrir): los guardados en users.dashboard_shortcuts o, si es
     * null, DashboardShortcuts::DEFAULT_KEYS; se descartan los que ya no puede abrir por haber perdido el permiso.
     */
    private function loadShortcuts(): void
    {
        $this->shortcuts = array_column(DashboardShortcuts::for(Auth::user()), 'key');
    }

    /**
     * Pantallas que el usuario puede elegir, por clave: las de MenuCatalog::visibleTo() (filtradas por permiso)
     * menos las excluidas del Inicio (DashboardShortcuts::EXCLUDED_KEYS).
     *
     * @return array<string, array{key: string, label: string, path: list<string>, url: string, icon: string, keywords: list<string>}>
     */
    #[Computed]
    public function shortcutCatalog(): array
    {
        return collect(DashboardShortcuts::available(Auth::user()))->keyBy('key')->all();
    }

    /**
     * Pantallas que aún no están en los accesos, para el selector "Agregar", ordenadas alfabéticamente.
     * Etiqueta = nombre + ruta del menú. Ej.: 'Artículos · Módulos · Administrativo'.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function shortcutOptions(): array
    {
        return collect($this->shortcutCatalog)->except($this->shortcuts)
            ->map(fn (array $item) => $item['label'].($item['path'] !== [] ? ' · '.implode(' · ', $item['path']) : ''))
            ->sort()->all();
    }

    /**
     * Agrega al final la pantalla elegida si existe en el catálogo del usuario y no está repetida; si no, la
     * ignora en silencio. Siempre limpia el selector. Solo cambia la lista de trabajo (falta guardar).
     */
    public function addShortcut(): void
    {
        if (isset($this->shortcutCatalog[$this->newShortcut]) && ! in_array($this->newShortcut, $this->shortcuts, true)) {
            $this->shortcuts[] = $this->newShortcut;
        }

        $this->newShortcut = '';
    }

    /** Quita un acceso de la lista de trabajo y reindexa (array_values) para que el orden siga siendo 0..n-1. */
    public function removeShortcut(string $key): void
    {
        $this->shortcuts = array_values(array_diff($this->shortcuts, [$key]));
    }

    /**
     * Sube (-1) o baja (+1) un acceso en el orden intercambiándolo con su vecino; cualquier $direction negativa
     * cuenta como -1 y el resto como +1. Ej.: [A, B, C], moveShortcut('C', -1) → [A, C, B]. Si la clave no
     * existe o ya está en el extremo (el vecino no existe), no hace nada.
     */
    public function moveShortcut(string $key, int $direction): void
    {
        $index = array_search($key, $this->shortcuts, true);
        $target = $index === false ? null : $index + ($direction < 0 ? -1 : 1);

        if ($target === null || ! isset($this->shortcuts[$target])) {
            return;
        }

        [$this->shortcuts[$index], $this->shortcuts[$target]] = [$this->shortcuts[$target], $this->shortcuts[$index]];
    }

    /**
     * Persiste la lista en el orden mostrado. DashboardShortcuts::save() quita repetidos y rechaza (error en
     * 'shortcuts', visible arriba de la lista) pantallas que el usuario no puede abrir o más de MAX = 24.
     * 'shortcuts-updated' muestra el aviso "Accesos guardados" durante 2 segundos.
     */
    public function saveShortcuts(): void
    {
        DashboardShortcuts::save(Auth::user(), $this->shortcuts);
        $this->dispatch('shortcuts-updated');
    }

    /**
     * Vuelve a la selección predeterminada del sistema: guarda null en users.dashboard_shortcuts, con lo que
     * se usa DEFAULT_KEYS (filtrada por permisos), y recarga la lista.
     */
    public function resetShortcuts(): void
    {
        DashboardShortcuts::reset(Auth::user());
        $this->loadShortcuts();
        $this->dispatch('shortcuts-updated');
    }
}; ?>

<section class="w-100">
    <x-pages::settings.layout heading="Accesos directos"
                              subheading="Elige y ordena las cajas que ves en Inicio. Solo aparecen las pantallas que tu rol puede abrir.">
        <div class="w-100" id="profile-shortcuts">
            @error('shortcuts')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror

            <div class="row g-3 mb-3">
                @if ($this->shortcutOptions !== [])
                    <div class="col-md-8">
                        <x-forms.searchable-select name="newShortcut" id="profile-new-shortcut" label="Agregar un acceso"
                                                   :options="$this->shortcutOptions" placeholder="Buscar pantalla…" />
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="button" class="btn btn-outline-primary w-100" wire:click="addShortcut" id="profile-add-shortcut">
                            <i class="bi bi-plus-lg"></i> Agregar
                        </button>
                    </div>
                @endif
            </div>

            @if ($shortcuts === [])
                <p class="text-body-secondary small mb-3">No tienes accesos directos: Inicio solo mostrará el saludo.</p>
            @else
                <ul class="list-group profile-shortcuts-list mb-3">
                    @foreach ($shortcuts as $index => $key)
                        @php $item = $this->shortcutCatalog[$key] ?? null; @endphp
                        @continue($item === null)
                        <li class="list-group-item d-flex align-items-center gap-3" wire:key="shortcut-{{ $key }}">
                            <span class="dashboard-shortcut-icon dashboard-shortcut-icon-sm"><i class="bi {{ $item['icon'] }}" aria-hidden="true"></i></span>
                            <span class="flex-grow-1">
                                <span class="fw-semibold">{{ $item['label'] }}</span>
                                @if ($item['path'] !== [])<span class="small text-body-secondary"> · {{ implode(' · ', $item['path']) }}</span>@endif
                            </span>
                            <x-tooltip text="Subir">
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-table-icon" wire:click="moveShortcut('{{ $key }}', -1)"
                                        @disabled($index === 0) aria-label="Subir {{ $item['label'] }}"><i class="bi bi-arrow-up"></i></button>
                            </x-tooltip>
                            <x-tooltip text="Bajar">
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-table-icon" wire:click="moveShortcut('{{ $key }}', 1)"
                                        @disabled($index === count($shortcuts) - 1) aria-label="Bajar {{ $item['label'] }}"><i class="bi bi-arrow-down"></i></button>
                            </x-tooltip>
                            <x-tooltip text="Quitar">
                                <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" wire:click="removeShortcut('{{ $key }}')"
                                        aria-label="Quitar {{ $item['label'] }}"><i class="bi bi-x-lg"></i></button>
                            </x-tooltip>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="form-actions">
                <button type="button" wire:click="saveShortcuts" class="btn btn-primary app-modal-submit" id="profile-save-shortcuts"
                        wire:loading.attr="disabled" wire:target="saveShortcuts">
                    <i class="bi bi-check2" wire:loading.remove wire:target="saveShortcuts" aria-hidden="true"></i>
                    <span class="spinner-border spinner-border-sm" wire:loading wire:target="saveShortcuts" aria-hidden="true"></span>
                    Guardar accesos
                </button>
                <button type="button" wire:click="resetShortcuts" class="btn btn-light" wire:loading.attr="disabled" wire:target="resetShortcuts">
                    Restaurar predeterminados
                </button>
                <span x-data="{ saved: false }" x-on:shortcuts-updated.window="saved = true; setTimeout(() => saved = false, 2000)"
                      x-show="saved" x-cloak class="text-success small">Accesos guardados</span>
            </div>
        </div>
    </x-pages::settings.layout>
</section>
