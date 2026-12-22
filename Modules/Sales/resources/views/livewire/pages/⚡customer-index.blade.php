<?php

use App\Enums\PersonType;
use App\Enums\RiskLevel;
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
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Sales\App\Actions\CustomerFormInvitations;
use Modules\Sales\App\Enums\CustomerChannel;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Models\Customer;

/**
 * Ventas → Clientes (ruta customers.index): clientes con su formato de vinculación y actualización (FO-300-14 natural,
 * FO-300-36 jurídica). Registrar (modal), editar el Borrador, ver el detalle, activar o inactivar, eliminar un registro
 * nunca aprobado, restaurar, auditoría y exportación. Muestra también los eliminados (fila roja).
 */
new #[Layout('layouts.app')] #[Title('Clientes')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'customers.index.filterIdentification-{authId}')] public string $filterIdentification = '';
    #[Session(key: 'customers.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'customers.index.filterPersonType-{authId}')] public string $filterPersonType = '';
    #[Session(key: 'customers.index.filterAssociate-{authId}')] public string $filterAssociate = '';
    #[Session(key: 'customers.index.filterChannel-{authId}')] public string $filterChannel = '';
    #[Session(key: 'customers.index.filterSegment-{authId}')] public string $filterSegment = '';
    #[Session(key: 'customers.index.filterPriceList-{authId}')] public string $filterPriceList = '';
    #[Session(key: 'customers.index.filterRisk-{authId}')] public string $filterRisk = '';
    #[Session(key: 'customers.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'customers.index.filterForm-{authId}')] public string $filterForm = '';
    #[Session(key: 'customers.index.perPage-{authId}')] public int $perPage = 50;
    #[Session(key: 'customers.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'customers.index.sortBy-{authId}')] public string $sortBy = 'name';
    #[Session(key: 'customers.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    protected function rowModelClass(): string { return Customer::class; }
    protected function computedRowsProperty(): string { return 'customers'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', Customer::class);
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Customer::query()->withTrashed()->with(['municipality:id,name', 'seller:id,name,lastname'])->withMax('legacyUpdates', 'year'));
    }

    #[Computed]
    public function customers(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Abre el detalle del único cliente marcado. */
    public function openDetail(): void
    {
        $ids = $this->selectedIds();

        if (count($ids) !== 1) {
            $this->toastError('Selecciona un solo cliente.');

            return;
        }

        $this->redirectRoute('customers.show', ['customer' => $ids[0]], navigate: true);
    }

    /** Máximo de clientes por envío masivo: los correos salen en la misma petición (sin colas en el hosting). */
    public const MAX_INVITATIONS = 50;

    /** Clientes omitidos en el último envío masivo, con su motivo ("NOMBRE: motivo"). */
    public array $invitationSkipped = [];

    /**
     * Envía el enlace del formato a los clientes marcados, cada uno a su correo propuesto (facturación o correo del
     * cliente), con CustomerFormInvitations::inviteMany. Los que no se pueden se listan sobre la tabla.
     */
    public function sendInvitations(CustomerFormInvitations $invitations): void
    {
        Gate::authorize('inviteAny', Customer::class);
        $ids = $this->selectedIds();

        if ($ids === []) {
            $this->toastError('Selecciona al menos un cliente.');

            return;
        }

        if (count($ids) > self::MAX_INVITATIONS) {
            $this->toastError('Envía el enlace a máximo '.self::MAX_INVITATIONS.' clientes a la vez.');

            return;
        }

        $user = auth()->user();
        abort_unless($user instanceof \App\Models\User, 403);
        $result = $invitations->inviteMany($ids, $user);
        $this->invitationSkipped = $result['skipped'];
        $this->clearSelection();
        unset($this->customers);

        $result['sent'] > 0
            ? $this->toastSuccess("Enlace enviado a {$result['sent']} cliente(s).".($result['skipped'] === [] ? '' : ' Algunos se omitieron: revisa el aviso.'))
            : $this->toastError('No se envió ningún enlace: revisa el aviso.');
    }

    #[On('customer-saved')]
    public function refreshCustomers(): void
    {
        unset($this->customers);
    }

    /** Nombre o razón social: por palabras. */
    public function filterByName(Builder $query, string $value): void
    {
        $query->search($value);
    }

    /** Asociado: "1" = sí, "0" = no. */
    public function filterByAssociate(Builder $query, string $value): void
    {
        $query->where('is_associate', $value === '1');
    }

    /**
     * Formato: "current" = aprobado y vigente, "expired" = aprobado y vencido, "none" = sin formato aprobado
     * (incluye los clientes de la carga inicial que solo tienen años del sistema anterior).
     */
    public function filterByForm(Builder $query, string $value): void
    {
        $today = now()->toDateString();

        match ($value) {
            'current' => $query->whereNotNull('current_version_id')->whereDate('next_update_on', '>=', $today),
            'expired' => $query->whereNotNull('current_version_id')->whereDate('next_update_on', '<', $today),
            'none' => $query->whereNull('current_version_id'),
            default => null,
        };
    }

    /** Texto de la columna Formato (también para la exportación). */
    public function formLabel(Customer $customer): string
    {
        $lastYear = $customer->getAttribute('legacy_updates_max_year');

        return match (true) {
            $customer->current_version_id !== null && $customer->next_update_on !== null => ($customer->next_update_on->isPast() ? 'Vencido ' : 'Vigente ').$customer->next_update_on->format('d/m/Y'),
            $lastYear !== null => 'Último '.$lastYear,
            default => 'Sin formato',
        };
    }

    protected function sortableColumns(): array
    {
        return ['identification', 'name', 'person_type', 'is_associate', 'channel', 'commercial_segment', 'price_list', 'risk_level', 'status'];
    }

    protected function exportFileName(): string { return 'clientes'; }

    protected function exportHeadings(): array
    {
        return ['Tipo de persona', 'Tipo de documento', 'Identificación', 'Nombre o razón social', 'Correo', 'Teléfono', 'Dirección', 'Municipio',
            'Asociado', 'Vinculado por', 'Quien vincula', 'Listado de precio', 'Canal', 'Segmento comercial', 'Nivel de riesgo', 'PEP', 'Formato', 'Fecha de vinculación', 'Estado'];
    }

    protected function exportRow(Model $row): array
    {
        if (! $row instanceof Customer) {
            return [];
        }

        return [
            $row->person_type->label(), $row->document_type->value, $row->identification, $row->name, $row->email, $row->phone, $row->address,
            $row->municipality?->name, $row->is_associate ? 'Sí' : 'No', $row->linked_by->label(), $row->linkerLabel(), $row->price_list,
            $row->channel?->label(), $row->commercial_segment, $row->risk_level?->label(), $row->is_pep ? 'Sí' : 'No',
            $this->formLabel($row), $row->linked_on?->format('d/m/Y'),
            $row->trashed() ? 'Eliminado' : $row->status->label(),
        ];
    }

    /** Fuente única de verdad: encabezado, filtro y orden de cada columna. */
    protected function columns(): array
    {
        return [
            'identification' => ['label' => 'Identificación', 'filter' => 'filterIdentification', 'hideable' => false],
            'name' => ['label' => 'Nombre o razón social', 'width' => 'lg', 'filter' => 'filterName', 'query' => 'filterByName', 'hideable' => false],
            'person_type' => ['label' => 'Tipo', 'filter' => 'filterPersonType', 'type' => 'select', 'options' => PersonType::options()],
            'is_associate' => ['label' => 'Asociado', 'filter' => 'filterAssociate', 'type' => 'select', 'options' => ['1' => 'Sí', '0' => 'No'], 'query' => 'filterByAssociate'],
            'channel' => ['label' => 'Canal', 'filter' => 'filterChannel', 'type' => 'select', 'options' => CustomerChannel::options()],
            'commercial_segment' => ['label' => 'Segmento', 'width' => 'sm', 'filter' => 'filterSegment', 'type' => 'select', 'options' => Customer::segmentOptions()],
            'price_list' => ['label' => 'Listado de precio', 'width' => 'sm', 'filter' => 'filterPriceList', 'type' => 'select', 'options' => Customer::priceListOptions()],
            'risk_level' => ['label' => 'Riesgo', 'filter' => 'filterRisk', 'type' => 'select', 'options' => RiskLevel::options()],
            'form' => ['label' => 'Formato', 'filter' => 'filterForm', 'type' => 'select', 'query' => 'filterByForm',
                'options' => ['current' => 'Vigente', 'expired' => 'Vencido', 'none' => 'Sin formato']],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => CustomerStatus::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Clientes</h4>
            <p class="text-muted small mb-0">Ventas · Vinculación y actualización de clientes (FO-300-14 persona natural · FO-300-36 persona jurídica). El cliente queda Pendiente hasta que se apruebe su formato.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->customers" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="customers" :model-class="Customer::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-customer-create" edit-event="open-customer-edit" edit-param="customerId">
                        @can('inviteAny', Customer::class)
                            <x-tooltip text="Enviar enlace del formato a los seleccionados (máximo {{ $this::MAX_INVITATIONS }})">
                                <button type="button" id="customers-invite" class="btn btn-sm btn-outline-primary btn-table-icon" aria-label="Enviar enlace del formato"
                                        @disabled(count($selected) === 0 && ! $selectAllMatching)
                                        x-on:click="confirmAction({ title: 'Enviar enlace del formato', text: 'Cada cliente seleccionado recibirá en su correo (facturación electrónica o correo del cliente) el enlace para diligenciar y firmar su formato.' }).then(() => $wire.sendInvitations()).catch(() => {})">
                                    <i class="bi bi-envelope-paper"></i>
                                </button>
                            </x-tooltip>
                        @endcan
                        <x-tooltip text="Ver detalle (selecciona uno)">
                            <button type="button" id="customers-detail" wire:click="openDetail" class="btn btn-sm btn-outline-primary btn-table-icon"
                                    aria-label="Ver detalle" @disabled(count($selected) !== 1)><i class="bi bi-eye"></i></button>
                        </x-tooltip>
                    </x-table.actions>
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    @if ($invitationSkipped !== [])
                        <div class="alert alert-warning d-flex gap-2" id="customers-invite-skipped">
                            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                            <div class="me-auto">
                                <strong>Clientes sin enlace ({{ count($invitationSkipped) }}):</strong>
                                <ul class="mb-0 small">
                                    @foreach ($invitationSkipped as $reason)<li>{{ $reason }}</li>@endforeach
                                </ul>
                            </div>
                            <button type="button" class="btn-close" aria-label="Cerrar" wire:click="$set('invitationSkipped', [])"></button>
                        </div>
                    @endif
                    <x-table.selection-banner :page-ids="$this->customers->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->customers->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->customers->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->customers as $customer)
                    <tr wire:key="customer-{{ $customer->id }}" class="{{ $this->rowStatusClass($customer) }}">
                        <x-table.row-checkbox :id="$customer->id" :selected="$selected" />
                        <td class="text-nowrap">{{ $customer->document_type->value }} {{ $customer->identification }}</td>
                        <td><a href="{{ route('customers.show', $customer->id) }}" wire:navigate wire:click.stop class="link-body-emphasis">{{ $customer->name }}</a></td>
                        <td>{{ $customer->person_type->label() }}</td>
                        <td class="text-center">
                            @if ($customer->is_associate)<span class="badge bg-primary">Asociado</span>@else - @endif
                        </td>
                        <td>{{ $customer->channel?->label() }}</td>
                        <td>{{ $customer->commercial_segment }}</td>
                        <td>{{ $customer->price_list }}</td>
                        <td class="text-nowrap">
                            @if ($customer->risk_level)<span class="badge {{ $customer->risk_level->badgeClass() }}">{{ $customer->risk_level->label() }}</span>@endif
                            @if ($customer->is_pep)<span class="badge bg-dark">PEP</span>@endif
                        </td>
                        <td class="text-nowrap">
                            @php $formLabel = $this->formLabel($customer); @endphp
                            <span @class(['small', 'text-danger' => str_starts_with($formLabel, 'Vencido'), 'text-muted' => ! str_starts_with($formLabel, 'Vigente') && ! str_starts_with($formLabel, 'Vencido')])>{{ $formLabel }}</span>
                        </td>
                        <td class="text-center">
                            @if ($customer->trashed())
                                <span class="badge bg-danger">Eliminado</span>
                            @else
                                <span class="badge {{ $customer->status->badgeClass() }}">{{ $customer->status->label() }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:sales::customers.customer-form-modal />
</div>
