<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Contracts;

use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;

/**
 * Detalle del contrato → Seguridad social y novedades (fase 5): listado estándar de las novedades de UN contrato, con
 * su modal, eliminar/restaurar, auditoría y una exportación que solo trae las de ese contrato. La columna Salario
 * solo aparece con employees-process. Un contrato terminado deja sus novedades en consulta (RN-10).
 *
 * @property-read Contract $contract
 * @property-read bool $canViewSalary
 * @property-read bool $editable
 * @property-read LengthAwarePaginator<int, ContractNovelty> $novelties
 */
final class ContractNoveltyList extends Component
{
    use ExportsRows, HasAuthScopedSession, HasBulkRowActions, HasColumnFilters, HasColumnVisibility, HasSortableColumns,
        Notifies, WithPagination;

    // Contrato del detalle; lo fija la página al montar el componente.
    #[Locked]
    public int $contractId;

    #[Session(key: 'employee-contracts.novelties.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'employee-contracts.novelties.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'employee-contracts.novelties.sortBy-{authId}')]
    public string $sortBy = 'starts_on';

    #[Session(key: 'employee-contracts.novelties.sortDirection-{authId}')]
    public string $sortDirection = 'desc';

    public function mount(int $contractId): void
    {
        $this->contractId = $contractId;
        Gate::authorize('viewAny', ContractNovelty::class);
    }

    #[Computed]
    public function contract(): Contract
    {
        return Contract::query()->findOrFail($this->contractId);
    }

    #[Computed]
    public function canViewSalary(): bool
    {
        return Gate::allows('viewSalary', Contract::class);
    }

    /** Las novedades admiten cambios: contrato activo (RN-10). */
    #[Computed]
    public function editable(): bool
    {
        return $this->contract->isActive();
    }

    /**
     * Novedades de ESTE contrato (incluidas las eliminadas): alimenta la tabla y la exportación.
     *
     * @return Builder<ContractNovelty>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(ContractNovelty::query()->withTrashed()->with('servicePoint:id,code,name')
            ->where('contract_id', $this->contractId));
    }

    /** @return LengthAwarePaginator<int, ContractNovelty> */
    #[Computed]
    public function novelties(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    #[On('contract-novelty-saved')]
    #[On('contract-saved')]
    public function refreshNovelties(): void
    {
        unset($this->novelties, $this->contract, $this->editable);
    }

    protected function rowModelClass(): string
    {
        return ContractNovelty::class;
    }

    protected function computedRowsProperty(): string
    {
        return 'novelties';
    }

    protected function restoreDeniedMessage(): string
    {
        return 'el contrato está terminado o la novedad se cruza con otra vigente; corrige las fechas primero.';
    }

    protected function sortableColumns(): array
    {
        return ['starts_on', 'position_name', 'contract_type', 'salary', 'eps', 'pension_fund', 'severance_fund', 'arl', 'arl_risk_level'];
    }

    protected function columns(): array
    {
        return array_filter([
            'starts_on' => ['label' => 'Vigencia', 'filter' => null, 'hideable' => false],
            'position_name' => ['label' => 'Cargo', 'filter' => null, 'width' => 'md'],
            'service_point_id' => ['label' => 'Sede', 'filter' => null, 'width' => 'sm'],
            'contract_type' => ['label' => 'Tipo de contrato', 'filter' => null, 'width' => 'md'],
            'salary' => $this->canViewSalary ? ['label' => 'Salario', 'filter' => null] : null,
            'eps' => ['label' => 'EPS', 'filter' => null, 'width' => 'sm'],
            'pension_fund' => ['label' => 'Pensiones', 'filter' => null, 'width' => 'sm'],
            'severance_fund' => ['label' => 'Cesantías', 'filter' => null, 'width' => 'sm'],
            'arl' => ['label' => 'ARL', 'filter' => null, 'width' => 'sm'],
            'arl_risk_level' => ['label' => 'Riesgo', 'filter' => null],
        ]);
    }

    /**
     * Celdas de la fila en el orden de columns() (null = guion).
     *
     * @return list<string|null>
     */
    public function cells(ContractNovelty $novelty): array
    {
        return array_values(array_filter([
            'starts_on' => $novelty->periodLabel(),
            'position_name' => $novelty->position_name,
            'service_point_id' => $novelty->servicePoint?->code.' · '.$novelty->servicePoint?->name,
            'contract_type' => $novelty->contract_type->label(),
            'salary' => $this->canViewSalary ? '$ '.number_format($novelty->salary, 0, ',', '.') : false,
            'eps' => $novelty->eps,
            'pension_fund' => $novelty->pension_fund,
            'severance_fund' => $novelty->severance_fund ?? 'Sin fondo',
            'arl' => $novelty->arl,
            'arl_risk_level' => $novelty->arl_risk_level->label(),
        ], fn (mixed $cell): bool => $cell !== false));
    }

    protected function exportFileName(): string
    {
        return 'novedades-'.$this->contract->identification;
    }

    /** @return list<string> */
    protected function exportHeadings(): array
    {
        return [...array_column($this->columns(), 'label'), 'Observaciones', 'Eliminado'];
    }

    /** @return list<mixed> */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof ContractNovelty) {
            return [];
        }

        return [...$this->cells($row), $row->observations, $row->trashed() ? 'Sí' : 'No'];
    }

    public function render(): View
    {
        return view('humanresources::livewire.contracts.contract-novelty-list');
    }
}
