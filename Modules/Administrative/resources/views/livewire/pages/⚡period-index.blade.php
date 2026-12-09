<?php

use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Actions\ClosePeriod;
use Modules\Administrative\App\Actions\GeneratePeriods;
use Modules\Administrative\App\Actions\UpdateAdministrativeSettings;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Administrativo → Períodos: períodos de requisiciones (mensual, bimestral o trimestral), generación del año
 * y parámetros del proceso (AdministrativeSettings).
 */
new #[Layout('layouts.app')] #[Title('Períodos')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'supply-periods.index.filterYear-{authId}')] public string $filterYear = '';
    #[Session(key: 'supply-periods.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'supply-periods.index.filterMonths-{authId}')] public string $filterMonths = '';
    #[Session(key: 'supply-periods.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'supply-periods.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'supply-periods.index.sortBy-{authId}')] public string $sortBy = 'starts_on';
    #[Session(key: 'supply-periods.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    // Modal "Generar períodos del año".
    public bool $showGenerate = false;

    public int|string $generateYear = '';

    // Modal "Parámetros del proceso".
    public bool $showSettings = false;

    /**
     * El modal se dibuja desde la carga de la página: el selector múltiple de cargos se enlaza (entangle) a
     * manager_positions, por eso la clave existe desde el inicio.
     *
     * @var array<string, mixed>
     */
    public array $settingsForm = ['manager_positions' => []];

    protected function rowModelClass(): string { return Period::class; }
    protected function computedRowsProperty(): string { return 'periods'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', Period::class);

        if (! session()->has("supply-periods.index.filterYear-{$this->authId}")) {
            $this->filterYear = (string) now()->year;
        }
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Period::query()->withTrashed()->withCount('requisitions'));
    }

    #[Computed]
    public function periods(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    #[On('period-saved')]
    public function refreshPeriods(): void
    {
        unset($this->periods);
    }

    public function filterByYear(Builder $query, string $value): void
    {
        $query->whereYear('starts_on', (int) $value);
    }

    /** @return array<string, string> */
    public function yearOptions(): array
    {
        return Period::withTrashed()->pluck('starts_on')->map(fn ($date) => $date->year)
            ->push(now()->year, now()->year + 1)->unique()->sortDesc()
            ->mapWithKeys(fn (int $year) => [(string) $year => (string) $year])->all();
    }

    protected function sortableColumns(): array
    {
        return ['name', 'months', 'starts_on', 'cutoff_on', 'review_deadline_on'];
    }

    /** Sobrescribe la eliminación masiva para explicar por qué se omiten períodos. */
    public function deleteSelected(): void
    {
        $this->runBulkAction('delete', fn (Period $row) => $row->delete(), 'eliminado(s)',
            'tienen requisiciones (un período con requisiciones no se elimina) o no tienes permiso.');
    }

    protected function restoreDeniedMessage(): ?string
    {
        return 'se cruzan con un período vigente (elimina o ajusta ese período antes de restaurar) o no tienes permiso.';
    }

    // ---- Cerrar y reabrir (decisión del 2026-12-09) ----

    /** Período seleccionado (uno solo, incluido eliminado) para los botones Cerrar y Reabrir; null si no hay uno. */
    #[Computed]
    public function selectedPeriod(): ?Period
    {
        return count($this->selected) === 1 ? Period::withTrashed()->find((int) $this->selected[0]) : null;
    }

    /** Cierra el período seleccionado con ClosePeriod (autoriza `close` = permiso process). */
    public function closeSelected(ClosePeriod $closePeriod): void
    {
        $period = $this->selectedPeriod ?? abort(404);
        Gate::authorize('close', $period);

        try {
            $drafts = $closePeriod->close($period);
        } catch (ValidationException $e) {
            $this->toastError((string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->clearSelection();
        unset($this->periods, $this->selectedPeriod);
        $this->toastSuccess("Período {$period->name} cerrado.".($drafts > 0 ? " {$drafts} borrador(es) quedaron No enviada." : ''));
    }

    /** Reabre el período seleccionado (autoriza `reopen` = permiso reverse). */
    public function reopenSelected(ClosePeriod $closePeriod): void
    {
        $period = $this->selectedPeriod ?? abort(404);
        Gate::authorize('reopen', $period);

        $closePeriod->reopen($period);

        $this->clearSelection();
        unset($this->periods, $this->selectedPeriod);
        $this->toastSuccess("Período {$period->name} reabierto.");
    }

    // ---- Generar períodos del año ----

    public function openGenerate(): void
    {
        Gate::authorize('create', Period::class);
        $this->resetErrorBag('generateYear');
        $this->generateYear = $this->filterYear !== '' ? (int) $this->filterYear : now()->year;
        $this->showGenerate = true;
    }

    public function generate(GeneratePeriods $generatePeriods): void
    {
        Gate::authorize('create', Period::class);
        $year = (int) $this->validate(['generateYear' => ['required', 'integer', 'between:2020,2100']], [], ['generateYear' => 'año'])['generateYear'];

        // Si una regla falla (ej. se cruza con un período existente), no se crea ninguno y se explica por qué.
        try {
            $created = $generatePeriods->execute($year);
        } catch (ValidationException $e) {
            $message = 'No se generaron los períodos de '.$year.': '.collect($e->errors())->flatten()->first();
            $this->addError('generateYear', $message);
            $this->toastError($message);

            return;
        }

        $this->showGenerate = false;
        $this->filterYear = (string) $year;
        $this->resetPage();
        unset($this->periods);

        $this->toastSuccess($created > 0 ? "Se crearon {$created} período(s) de {$year}." : "El año {$year} ya tiene sus períodos: no se creó ninguno.");
    }

    // ---- Parámetros del proceso ----

    public function openSettings(): void
    {
        Gate::authorize('supply-periods-update');
        $settings = app(AdministrativeSettings::class);
        $this->settingsForm = [
            'period_months' => $settings->period_months,
            'cutoff_day' => $settings->cutoff_day,
            'review_business_days' => $settings->review_business_days,
            'delivery_mode' => $settings->delivery_mode,
            'receipt_alert_business_days' => $settings->receipt_alert_business_days,
            'consumption_periods' => $settings->consumption_periods,
            'consumption_tolerance_percent' => $settings->consumption_tolerance_percent,
            'manager_positions' => array_map('strval', $settings->managerPositionIds()),
            'purchase_order_prefix' => $settings->purchase_order_prefix,
            'purchase_order_next_number' => $settings->purchase_order_next_number,
            'purchase_order_number_on' => $settings->purchase_order_number_on,
            'purchase_order_electronic_signature' => $settings->purchase_order_electronic_signature,
        ];
        $this->resetErrorBag();
        $this->showSettings = true;
    }

    public function saveSettings(UpdateAdministrativeSettings $updateSettings): void
    {
        Gate::authorize('supply-periods-update');

        $data = $this->validate([
            'settingsForm.period_months' => ['required', 'integer', Rule::in(array_keys(AdministrativeSettings::PERIOD_OPTIONS))],
            'settingsForm.cutoff_day' => ['required', 'integer', 'between:1,28'],
            'settingsForm.review_business_days' => ['required', 'integer', 'between:0,15'],
            'settingsForm.delivery_mode' => ['required', Rule::in(array_keys(AdministrativeSettings::DELIVERY_MODES))],
            'settingsForm.receipt_alert_business_days' => ['required', 'integer', 'between:1,60'],
            'settingsForm.consumption_periods' => ['required', 'integer', 'between:1,12'],
            'settingsForm.consumption_tolerance_percent' => ['required', 'integer', 'between:0,500'],
            'settingsForm.manager_positions' => ['array'],
            'settingsForm.manager_positions.*' => ['integer', Rule::in(array_keys($this->positionOptions()))],
            'settingsForm.purchase_order_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]*$/'],
            'settingsForm.purchase_order_next_number' => ['required', 'integer', 'min:1', 'max:99999999'],
            'settingsForm.purchase_order_number_on' => ['required', Rule::in(array_keys(AdministrativeSettings::PURCHASE_ORDER_NUMBER_ON))],
            'settingsForm.purchase_order_electronic_signature' => ['boolean'],
        ], [], [
            'settingsForm.purchase_order_prefix' => 'prefijo', 'settingsForm.purchase_order_next_number' => 'siguiente número',
            'settingsForm.purchase_order_number_on' => 'momento del número',
            'settingsForm.manager_positions.*' => 'cargo',
            'settingsForm.period_months' => 'frecuencia', 'settingsForm.cutoff_day' => 'día de corte',
            'settingsForm.review_business_days' => 'días de revisión',
            'settingsForm.delivery_mode' => 'modo de entrega', 'settingsForm.receipt_alert_business_days' => 'días para alertar el recibido',
            'settingsForm.consumption_periods' => 'períodos para el promedio',
            'settingsForm.consumption_tolerance_percent' => 'tolerancia',
        ])['settingsForm'];

        $positions = array_values(array_unique(array_map('intval', $data['manager_positions'] ?? [])));
        $prefix = strtoupper(trim((string) ($data['purchase_order_prefix'] ?? '')));
        unset($data['manager_positions'], $data['purchase_order_prefix']);

        $updateSettings->execute([
            ...array_map(fn ($value) => is_numeric($value) ? (int) $value : $value, $data),
            'manager_positions' => $positions,
            'purchase_order_prefix' => $prefix,
            'purchase_order_electronic_signature' => (bool) ($data['purchase_order_electronic_signature'] ?? false),
        ]);

        $this->showSettings = false;
        $this->toastSuccess('Parámetros guardados. Aplican a los períodos que se generen desde ahora.');
    }

    /** @return array<int, string> */
    public function periodOptions(): array
    {
        return AdministrativeSettings::PERIOD_OPTIONS;
    }

    /** @return array<int, string> Cargos de Talento Humano (activos). */
    public function positionOptions(): array
    {
        return HrCharacteristicOption::optionsFor(HrCharacteristic::POSITIONS_CODE);
    }

    /** @return array<string, string> */
    public function deliveryModes(): array
    {
        return AdministrativeSettings::DELIVERY_MODES;
    }

    // ---- Exportación ----

    protected function exportFileName(): string { return 'periodos-requisiciones'; }

    protected function exportHeadings(): array
    {
        return ['Período', 'Meses', 'Inicio', 'Fin', 'Apertura de pedidos', 'Corte', 'Plazo de revisión', 'Etapa', 'Requisiciones', 'Eliminado'];
    }

    /** @param Period $row */
    protected function exportRow(Model $row): array
    {
        return [
            $row->name, $row->months, $row->starts_on->format('d/m/Y'), $row->ends_on->format('d/m/Y'), $row->opens_on->format('d/m/Y'), $row->cutoff_on->format('d/m/Y'),
            $row->review_deadline_on->format('d/m/Y'), $row->phaseLabel(), $row->getAttribute('requisitions_count'), $row->trashed() ? 'Sí' : 'No',
        ];
    }

    protected function columns(): array
    {
        return [
            'name' => ['label' => 'Período', 'filter' => 'filterName', 'hideable' => false],
            'months' => ['label' => 'Duración', 'filter' => 'filterMonths', 'type' => 'select', 'options' => array_map('strval', AdministrativeSettings::PERIOD_OPTIONS)],
            'starts_on' => ['label' => 'Desde – hasta', 'filter' => 'filterYear', 'type' => 'select', 'options' => $this->yearOptions(), 'query' => 'filterByYear'],
            'cutoff_on' => ['label' => 'Pedidos (apertura – corte)', 'filter' => null],
            'review_deadline_on' => ['label' => 'Plazo de revisión', 'filter' => null],
            'phase' => ['label' => 'Etapa', 'filter' => null],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Períodos</h4>
            <p class="text-muted small mb-0">Plazos de las requisiciones: los empleados piden el mes anterior al período, desde el día 1 hasta el corte, y el director revisa hasta el plazo de revisión.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->periods" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="supply-periods" :model-class="Period::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-period-create" edit-event="open-period-edit" edit-param="periodId" :toggle="false">
                        @can('supply-periods-create')
                            <x-tooltip text="Generar períodos del año">
                                <button type="button" id="periods-generate" wire:click="openGenerate" class="btn btn-sm btn-outline-primary btn-table-icon"
                                        aria-label="Generar períodos del año"><i class="bi bi-calendar-plus"></i></button>
                            </x-tooltip>
                        @endcan
                        @can('supply-periods-process')
                            @php($canClose = $this->selectedPeriod !== null && auth()->user()->can('close', $this->selectedPeriod))
                            <x-tooltip text="Cerrar período (selecciona uno)">
                                <button type="button" id="periods-close" class="btn btn-sm btn-outline-dark btn-table-icon" aria-label="Cerrar período"
                                        @disabled(! $canClose)
                                        x-on:click="confirmAction({ title: '¿Cerrar el período?', text: 'Queda solo para consulta: sin extraordinarias, devoluciones ni prórrogas. Los borradores pasan a No enviada.', confirmButtonText: 'Cerrar período' }).then(() => $wire.closeSelected()).catch(() => {})">
                                    <i class="bi bi-lock"></i>
                                </button>
                            </x-tooltip>
                        @endcan
                        @can('supply-periods-reverse')
                            @php($canReopen = $this->selectedPeriod !== null && auth()->user()->can('reopen', $this->selectedPeriod))
                            <x-tooltip text="Reabrir período cerrado">
                                <button type="button" id="periods-reopen" class="btn btn-sm btn-outline-dark btn-table-icon" aria-label="Reabrir período"
                                        @disabled(! $canReopen)
                                        x-on:click="confirmAction({ title: '¿Reabrir el período?', text: 'Vuelve a su etapa anterior (Abierto o En gestión).', confirmButtonText: 'Reabrir' }).then(() => $wire.reopenSelected()).catch(() => {})">
                                    <i class="bi bi-unlock"></i>
                                </button>
                            </x-tooltip>
                        @endcan
                        @can('supply-periods-update')
                            <x-tooltip text="Parámetros del proceso">
                                <button type="button" id="periods-settings" wire:click="openSettings" class="btn btn-sm btn-outline-secondary btn-table-icon"
                                        aria-label="Parámetros del proceso"><i class="bi bi-sliders"></i></button>
                            </x-tooltip>
                        @endcan
                    </x-table.actions>
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->periods->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->periods->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->periods->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->periods as $period)
                    <tr wire:key="period-{{ $period->id }}" class="{{ $this->rowStatusClass($period) }}">
                        <x-table.row-checkbox :id="$period->id" :selected="$selected" />
                        <td class="text-nowrap fw-semibold">
                            {{ $period->name }} @if ($period->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif
                            <div class="small text-body-secondary fw-normal">{{ $period->getAttribute('requisitions_count') }} requisición(es)</div>
                        </td>
                        <td>{{ AdministrativeSettings::PERIOD_OPTIONS[$period->months] ?? $period->months.' meses' }}</td>
                        <td class="text-nowrap">{{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }}</td>
                        <td class="text-nowrap">{{ $period->opens_on->format('d/m/Y') }} – {{ $period->cutoff_on->format('d/m/Y') }}</td>
                        <td class="text-nowrap">{{ $period->review_deadline_on->format('d/m/Y') }}</td>
                        <td><span class="badge {{ $period->phaseBadgeClass() }}">{{ $period->phaseLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Sin períodos. Usa "Generar períodos del año".</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <x-modal wire-model="showGenerate" title="Generar períodos del año" subtitle="Con la frecuencia de los parámetros del proceso" icon="bi-calendar-plus" size="md">
        <div class="modal-body">
            <p class="small text-body-secondary">
                Se crean los períodos del año con la frecuencia vigente ({{ AdministrativeSettings::PERIOD_OPTIONS[app(AdministrativeSettings::class)->period_months] ?? '' }}),
                empezando después del último período existente. Los períodos ya creados no cambian.
            </p>
            <div class="row g-3">
                <div class="col-md-5">
                    <x-forms.input name="generateYear" id="periods-generate-year" label="Año" type="number" min="2020" max="2100" required />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="generate" submit-label="Generar" submit-icon="bi-calendar-plus" target="generate" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire-model="showSettings" title="Parámetros del proceso" subtitle="Requisiciones de aseo, papelería y cafetería" icon="bi-sliders" size="lg">
        <div class="modal-body">
            <x-forms.section title="Períodos" icon="bi-calendar3"
                             description="Un cambio aplica solo a los períodos que se generen después; los ya creados conservan sus fechas.">
                <div class="col-md-4">
                    <x-forms.select name="settingsForm.period_months" id="settings-period-months" label="Frecuencia" required :options="$this->periodOptions()" />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="settingsForm.cutoff_day" id="settings-cutoff-day" label="Día de corte" type="number" min="1" max="28" required
                                   hint="Del mes anterior al inicio del período (los pedidos se reciben desde el día 1 de ese mes); si no es hábil, pasa al siguiente día hábil." />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="settingsForm.review_business_days" id="settings-review-days" label="Días hábiles de revisión" type="number" min="0" max="15" required
                                   hint="Plazo del director después del corte." />
                </div>
            </x-forms.section>
            <x-forms.section title="Administrativa" icon="bi-person-gear"
                             description="Prórrogas, aprobación por vencimiento y extraordinarias las hace quien tenga el permiso de procesar en Períodos y requisiciones.">
                <div class="col-12">
                    <x-forms.searchable-select name="settingsForm.manager_positions" id="settings-manager-positions" label="Cargos que gestionan las requisiciones"
                                               :options="$this->positionOptions()" multiple placeholder="Buscar cargo…"
                                               hint="Reciben los avisos de Administrativa (plazos vencidos, requisiciones sin director) si además tienen ese permiso. Vacío: todos los que tengan el permiso." />
                </div>
            </x-forms.section>
            <x-forms.section title="Entrega y recibido" icon="bi-box-seam">
                <div class="col-md-8">
                    <x-forms.select name="settingsForm.delivery_mode" id="settings-delivery-mode" label="Modo de entrega" required :options="$this->deliveryModes()"
                                    hint="Una sola entrega: lo que no se entregue de inventario exige su motivo. Varias: lo pendiente espera la siguiente entrega." />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="settingsForm.receipt_alert_business_days" id="settings-receipt-alert" label="Alertar recibido después de (días hábiles)"
                                   type="number" min="1" max="60" required
                                   hint="El reporte de entregas resalta las entregas sin confirmar que superan estos días." />
                </div>
            </x-forms.section>
            <x-forms.section title="Órdenes de compra" icon="bi-receipt"
                             description="Numeración: continúa la del sistema anterior y no se reinicia cada año.">
                <div class="col-md-3">
                    <x-forms.input name="settingsForm.purchase_order_prefix" id="settings-po-prefix" label="Prefijo" maxlength="10" hint="Vacío = solo el número." />
                </div>
                <div class="col-md-4">
                    <x-forms.input name="settingsForm.purchase_order_next_number" id="settings-po-next" label="Siguiente número" type="number" min="1" required />
                </div>
                <div class="col-md-5">
                    <x-forms.select name="settingsForm.purchase_order_number_on" id="settings-po-number-on" label="Asignar el número" required
                                    :options="\Modules\Administrative\App\Settings\AdministrativeSettings::PURCHASE_ORDER_NUMBER_ON" />
                </div>
                <div class="col-12">
                    <x-forms.checkbox name="settingsForm.purchase_order_electronic_signature" id="settings-po-signature"
                                      label="Firmar electrónicamente las órdenes de compra"
                                      hint="Revisar y Aprobar piden la contraseña y el PDF lleva el sello con el código de verificación. Apagado, las firmas se hacen a mano en el PDF." />
                </div>
            </x-forms.section>
            <x-forms.section title="Alertas de consumo" icon="bi-graph-up"
                             description="Comparan lo pedido contra el promedio mensual de los últimos períodos.">
                <div class="col-md-6">
                    <x-forms.input name="settingsForm.consumption_periods" id="settings-consumption-periods" label="Períodos para el promedio" type="number" min="1" max="12" required />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="settingsForm.consumption_tolerance_percent" id="settings-tolerance" label="Tolerancia sobre el promedio (%)" type="number" min="0" max="500" required />
                </div>
            </x-forms.section>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveSettings" target="saveSettings" />
        </x-slot:footer>
    </x-modal>

    <livewire:administrative::periods.period-form-modal />
</div>
