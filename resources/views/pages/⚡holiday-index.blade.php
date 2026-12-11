<?php

use App\Actions\Holidays\GenerateColombianHolidays;
use App\Actions\Holidays\UpdateWorkingDays;
use App\Contracts\RowImporter;
use App\Imports\HolidayImporter;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
use App\Models\Holiday;
use App\Settings\CompanySettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Configuración → Festivos: días no hábiles para los plazos de la aplicación (App\Support\BusinessDays).
 * Se registran a mano, por Excel o generando los de Colombia de un año (Ley 51 de 1983).
 *
 * Tabla holidays (sin estado: un festivo eliminado deja de contar y no se regenera).
 * Permisos holidays-*: read consulta, create agrega y genera, update edita y cambia el
 * interruptor del sábado, delete/reverse eliminan y restauran, import carga Excel.
 */
new #[Layout('layouts.app')] #[Title('Festivos')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, ImportsRows, Notifies;

    // Filtros, tamaño de página, columnas ocultas y orden recordados por usuario ({authId}).
    // filterYear vacío = todos los años; en la primera visita mount() pone el año en curso.
    // Por defecto 25 filas (un año tiene 18 festivos y cabe en una página) y orden por fecha ascendente.
    #[Session(key: 'holidays.index.filterYear-{authId}')] public string $filterYear = '';
    #[Session(key: 'holidays.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'holidays.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'holidays.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'holidays.index.sortBy-{authId}')] public string $sortBy = 'date';
    #[Session(key: 'holidays.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    // Modal "Generar festivos de Colombia".
    public bool $showGenerate = false;

    // Año a generar; openGenerate() lo propone (año filtrado o el actual) y generate() lo valida.
    public int|string $generateYear = '';

    // Modelo y propiedad computada que usan las acciones masivas de HasBulkRowActions.
    protected function rowModelClass(): string { return Holiday::class; }
    protected function computedRowsProperty(): string { return 'holidays'; }

    /** Exige holidays-read (viewAny) y fija el filtro de año inicial. */
    public function mount(): void
    {
        Gate::authorize('viewAny', Holiday::class);

        // En la primera visita se muestra el año en curso; luego se respeta el filtro elegido (incluso "Todos").
        if (! session()->has("holidays.index.filterYear-{$this->authId}")) {
            $this->filterYear = (string) now()->year;
        }
    }

    /** Consulta base del listado y la exportación, incluidos los eliminados. */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Holiday::query()->withTrashed());
    }

    /** Página actual: consulta base + orden; tamaño validado (10/25/50/100, si no 10). */
    #[Computed]
    public function holidays(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Recalcula la página cuando el modal crea o edita un festivo. */
    #[On('holiday-saved')]
    public function refreshHolidays(): void
    {
        unset($this->holidays);
    }

    /** Filtro de la columna Fecha ('query' en columns()): año exacto con el scope ofYear. Ej.: "2026". */
    public function filterByYear(Builder $query, string $value): void
    {
        $query->ofYear((int) $value);
    }

    /**
     * Años del filtro: los registrados más el actual y el siguiente.
     *
     * Incluye los años de festivos eliminados, sin repetidos y del más reciente al más
     * antiguo. Ej.: con festivos de 2025 y 2026 y hoy en 2026 → ['2027', '2026', '2025'].
     *
     * @return array<string, string>
     */
    public function yearOptions(): array
    {
        $years = Holiday::withTrashed()->pluck('date')->map(fn ($date) => $date->year)
            ->push(now()->year, now()->year + 1)->unique()->sortDesc()->values();

        return $years->mapWithKeys(fn (int $year) => [(string) $year => (string) $year])->all();
    }

    /** Abre el modal de generación (holidays-create) proponiendo el año filtrado o el actual. */
    public function openGenerate(): void
    {
        Gate::authorize('create', Holiday::class);

        $this->resetErrorBag('generateYear');
        $this->generateYear = $this->filterYear !== '' ? (int) $this->filterYear : now()->year;
        $this->showGenerate = true;
    }

    /**
     * Genera los festivos de Colombia del año elegido (holidays-create).
     *
     * Año entre 1984 (primer año completo con la Ley 51 de 1983) y 2200. La acción solo
     * agrega las fechas que faltan, así que repetirla no duplica nada y no revive los
     * festivos eliminados. Ej.: si 2027 ya tiene 16 de 18 festivos, agrega 2 y avisa
     * "Se agregaron 2 festivo(s)". Al terminar filtra el listado por ese año.
     */
    public function generate(GenerateColombianHolidays $generateHolidays): void
    {
        Gate::authorize('create', Holiday::class);

        $year = (int) $this->validate(
            ['generateYear' => ['required', 'integer', 'between:1984,2200']],
            [],
            ['generateYear' => 'año'],
        )['generateYear'];

        $created = $generateHolidays->execute($year);

        $this->showGenerate = false;
        $this->filterYear = (string) $year;
        $this->resetPage();
        $this->clearSelection();
        unset($this->holidays);

        $this->toastSuccess($created > 0
            ? "Se agregaron {$created} festivo(s) de {$year}."
            : "Los festivos de {$year} ya estaban registrados: no se agregó ninguno.");
    }

    /** El sábado cuenta hoy como día hábil (se guarda en CompanySettings y se edita en esta pantalla). */
    #[Computed]
    public function saturdayIsBusinessDay(): bool
    {
        return app(CompanySettings::class)->saturday_is_business_day;
    }

    /** Calendario laboral: marca o desmarca el sábado como día hábil (permiso holidays-update). */
    public function setSaturdayBusinessDay(bool $value): void
    {
        Gate::authorize('holidays-update');

        app(UpdateWorkingDays::class)->execute($value);
        unset($this->saturdayIsBusinessDay);

        $this->toastSuccess($value
            ? 'El sábado ahora es día hábil: los plazos cuentan de lunes a sábado.'
            : 'El sábado ya no es día hábil: los plazos cuentan de lunes a viernes.');
    }

    /** Importador: clave `date`, acepta fecha como serie de Excel o d/m/Y. */
    protected function importer(): RowImporter
    {
        return new HolidayImporter;
    }

    /** Tras importar: limpia la selección y recarga la página. */
    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->holidays);
    }

    protected function exportFileName(): string { return 'festivos'; }

    protected function exportHeadings(): array
    {
        return ['Fecha', 'Día', 'Nombre', 'Eliminado'];
    }

    /** @param Holiday $row */
    protected function exportRow(Model $row): array
    {
        return [$row->date->format('d/m/Y'), $row->weekdayName(), $row->name, $row->trashed() ? 'Sí' : 'No'];
    }

    /**
     * Fuente única de verdad: encabezado, filtro y orden de cada columna.
     * Fecha se filtra por año (select con yearOptions(), resuelto en filterByYear()).
     */
    protected function columns(): array
    {
        return [
            'date' => ['label' => 'Fecha', 'filter' => 'filterYear', 'type' => 'select', 'options' => $this->yearOptions(), 'query' => 'filterByYear'],
            'name' => ['label' => 'Nombre', 'width' => 'xl', 'filter' => 'filterName', 'hideable' => false],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <h4 class="card-title mb-0">Festivos</h4>
                    <p class="text-muted small mb-0">Días no hábiles para los plazos y fechas de corte. Los domingos nunca son hábiles.</p>
                </div>

                {{-- Calendario laboral: el sábado hoy no es hábil, pero puede llegar a serlo. --}}
                @php $saturday = $this->saturdayIsBusinessDay; @endphp
                <div id="holidays-working-days" class="border rounded px-3 py-2" wire:key="working-days-{{ $saturday ? 'on' : 'off' }}">
                    <div class="form-check form-switch mb-0">
                        <input id="holidays-saturday" type="checkbox" role="switch" class="form-check-input" @checked($saturday)
                               @cannot('holidays-update') disabled @endcannot
                               x-on:click.prevent="confirmAction({
                                   title: '{{ $saturday ? 'Sábado no hábil' : 'Sábado hábil' }}',
                                   text: '{{ $saturday ? 'Los plazos en días hábiles contarán de lunes a viernes.' : 'Los plazos en días hábiles contarán de lunes a sábado.' }} Aplica a los cálculos desde ahora.',
                               }).then(() => $wire.setSaturdayBusinessDay({{ $saturday ? 'false' : 'true' }})).catch(() => {})">
                        <label class="form-check-label" for="holidays-saturday">El sábado es día hábil</label>
                    </div>
                    <div class="form-text mt-0">Días hábiles: {{ $saturday ? 'lunes a sábado' : 'lunes a viernes' }}, sin festivos.</div>
                </div>
            </div>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->holidays" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="holidays" :model-class="Holiday::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-holiday-create" edit-event="open-holiday-edit" edit-param="holidayId" :toggle="false"
                                     importable :import-errors="$importErrors" import-key-label="Fecha">
                        @can('holidays-create')
                            <x-tooltip text="Generar festivos de Colombia">
                                <button type="button" id="holidays-generate" wire:click="openGenerate" wire:loading.attr="disabled" wire:target="openGenerate"
                                        class="btn btn-sm btn-outline-primary btn-table-icon" aria-label="Generar festivos de Colombia">
                                    <i class="bi bi-calendar-plus"></i>
                                </button>
                            </x-tooltip>
                        @endcan
                    </x-table.actions>
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->holidays->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->holidays->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->holidays->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->holidays as $holiday)
                    <tr wire:key="holiday-{{ $holiday->id }}" class="{{ $this->rowStatusClass($holiday) }}">
                        <x-table.row-checkbox :id="$holiday->id" :selected="$selected" />
                        <td class="text-nowrap" style="width: 25%;">
                            {{ $holiday->date->format('d/m/Y') }} <span class="text-body-secondary">· {{ $holiday->weekdayName() }}</span>
                            @if ($holiday->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif
                        </td>
                        <td style="width: 75%;">{{ $holiday->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <x-modal wire-model="showGenerate" title="Generar festivos de Colombia" subtitle="Ley 51 de 1983 (Ley Emiliani)" icon="bi-calendar-plus" size="md">
        <div class="modal-body">
            <p class="small text-body-secondary">
                Se calculan los 18 festivos del año: fijos, trasladados al lunes y los que dependen de la Semana Santa.
                Solo se agregan las fechas que faltan: no se cambian los nombres editados ni se recrean los festivos eliminados.
            </p>
            <div class="row g-3">
                <div class="col-md-5">
                    <x-forms.input name="generateYear" id="holidays-generate-year" label="Año" type="number" min="1984" max="2200" required />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="generate" submit-label="Generar" submit-icon="bi-calendar-plus" target="generate" />
        </x-slot:footer>
    </x-modal>

    <livewire:holidays.holiday-form-modal />
</div>
