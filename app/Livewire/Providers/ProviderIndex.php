<?php

declare(strict_types=1);

namespace App\Livewire\Providers;

use App\Enums\PersonType;
use App\Enums\ProviderFormStatus;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Enums\RiskLevel;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Models\ProviderLinkage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Listado de proveedores de un proceso: sus vinculaciones con los terceros.
 *
 * Lo extienden las páginas SFC de cada módulo (Administrative y Shopping), que solo fijan el
 * tipo en scope() y su título e incluyen la vista común livewire.providers.provider-index-body.
 * Filtros, orden y columnas se guardan por usuario y por tipo de proveedor.
 *
 * Escucha provider-saved (de los modales) para refrescar la tabla. Autoriza viewAny del scope en
 * mount(); las acciones masivas autorizan fila por fila (delete, toggle) con ProviderLinkagePolicy.
 * Valores por defecto: 10 filas por página, orden por nombre ascendente, sin filtros.
 */
abstract class ProviderIndex extends Component
{
    use ExportsRows, HasAuthScopedSession, HasBulkRowActions, HasColumnFilters,
        HasColumnVisibility, HasSortableColumns, Notifies, WithPagination;

    // Tipo de proveedor como texto, para las claves de sesión (se fija en boot()).
    public string $scopeKey = '';

    #[Session(key: 'providers.index.filterIdentification-{scopeKey}-{authId}')]
    public string $filterIdentification = '';

    #[Session(key: 'providers.index.filterName-{scopeKey}-{authId}')]
    public string $filterName = '';

    #[Session(key: 'providers.index.filterPersonType-{scopeKey}-{authId}')]
    public string $filterPersonType = '';

    #[Session(key: 'providers.index.filterRisk-{scopeKey}-{authId}')]
    public string $filterRisk = '';

    #[Session(key: 'providers.index.filterStatus-{scopeKey}-{authId}')]
    public string $filterStatus = '';

    // Valor de ProviderFormStatus; se resuelve con filterByFormStatus() porque el estado se calcula.
    #[Session(key: 'providers.index.filterFormStatus-{scopeKey}-{authId}')]
    public string $filterFormStatus = '';

    // Solo se usa en Administrativo (columna Criterio de evaluación).
    #[Session(key: 'providers.index.filterCriterion-{scopeKey}-{authId}')]
    public string $filterCriterion = '';

    #[Session(key: 'providers.index.perPage-{scopeKey}-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'providers.index.hiddenColumns-{scopeKey}-{authId}')]
    public array $hiddenColumns = [];

    // Llave de columns(); 'open_version' activa el orden calculado de applySort().
    #[Session(key: 'providers.index.sortBy-{scopeKey}-{authId}')]
    public string $sortBy = 'providers.name';

    #[Session(key: 'providers.index.sortDirection-{scopeKey}-{authId}')]
    public string $sortDirection = 'asc';

    /** Tipo de proveedor que gestiona la pantalla. */
    abstract protected function scope(): ProviderScope;

    /**
     * Fija scopeKey en cada petición (boot corre en todas, también antes de mount), así las
     * claves #[Session] de Administrativo y Comercial no se mezclan.
     */
    public function boot(): void
    {
        $this->scopeKey = $this->scope()->value;
    }

    /** Exige el permiso read del tipo de proveedor de la pantalla. */
    public function mount(): void
    {
        Gate::authorize('viewAny', [ProviderLinkage::class, $this->scope()]);
    }

    /** Modelo de las filas para las acciones masivas (HasBulkRowActions). */
    protected function rowModelClass(): string
    {
        return ProviderLinkage::class;
    }

    /** Propiedad computada que se refresca tras una acción masiva. */
    protected function computedRowsProperty(): string
    {
        return 'linkages';
    }

    /**
     * Vinculaciones del proceso con los datos del tercero (incluidas las eliminadas).
     * Se une con providers para filtrar y ordenar por sus columnas; el select limita el resultado
     * a las columnas de provider_linkages para que el join no pise id ni timestamps. La misma
     * consulta alimenta la tabla, la selección ampliada y la exportación.
     *
     * @return Builder<ProviderLinkage>
     */
    protected function baseQuery(): Builder
    {
        $query = ProviderLinkage::query()->withTrashed()
            ->join('providers', 'providers.id', '=', 'provider_linkages.provider_id')
            ->select('provider_linkages.*')
            ->where('provider_linkages.scope', $this->scope())
            ->with(['provider.openVersion', 'provider.latestVersion', 'evaluationCriterion']);

        return $this->applyColumnFilters($query);
    }

    /**
     * Página actual del listado, filtrada y ordenada.
     *
     * @return LengthAwarePaginator<int, ProviderLinkage>
     */
    #[Computed]
    public function linkages(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Escucha provider-saved: descarta la página en caché para volver a consultarla. */
    #[On('provider-saved')]
    public function refreshLinkages(): void
    {
        unset($this->linkages);
    }

    /**
     * Edición: una sola vinculación seleccionada de un proveedor básico, con un Borrador abierto o,
     * si está aprobado y sin versión en trámite, que el usuario pueda abrir su actualización.
     * Habilita el botón Editar; el modal (open-provider-edit) decide cuál de los tres casos abrir.
     */
    public function singleEditableSelected(): bool
    {
        if (count($this->selected) !== 1) {
            return false;
        }

        $linkage = ProviderLinkage::with('provider.openVersion')->find($this->selectedIds()[0]);

        return $linkage !== null
            && (Gate::allows('updateBasic', $linkage) || Gate::allows('update', $linkage) || Gate::allows('startUpdate', $linkage));
    }

    /**
     * Abre el detalle de la única vinculación seleccionada (no aplica con la selección ampliada).
     * Solo busca vinculaciones de este scope y autoriza view.
     */
    public function viewSelected(): void
    {
        if ($this->selectAllMatching || count($this->selected) !== 1) {
            return;
        }

        $linkage = ProviderLinkage::query()->where('scope', $this->scope())->findOrFail($this->selectedIds()[0]);
        Gate::authorize('view', $linkage);

        $this->redirectRoute($this->showRoute(), ['linkage' => $linkage->id], navigate: true);
    }

    /**
     * Elimina las vinculaciones seleccionadas que la Policy permite (delete: Pendientes o
     * Rechazadas); las demás se omiten y se informan con el mensaje indicado.
     */
    public function deleteSelected(): void
    {
        $this->runBulkAction('delete', fn (ProviderLinkage $row) => $row->delete(), 'eliminado(s)',
            'solo se eliminan vinculaciones Pendientes o Rechazadas (las aprobadas se inactivan).');
    }

    /**
     * Activa/inactiva las vinculaciones aprobadas seleccionadas (toggle); omite e informa las demás.
     * Las que al activarse quedan Pendientes (su director no firmó el FO-300-01 vigente) se avisan aparte.
     */
    public function toggleSelected(): void
    {
        $pending = 0;
        $this->runBulkAction('toggle', function (ProviderLinkage $row) use (&$pending): void {
            $row->toggleStatus();
            $pending += $row->status === ProviderLinkageStatus::Pending ? 1 : 0;
        }, 'actualizado(s)', 'solo se activan o inactivan vinculaciones aprobadas.');

        if ($pending > 0) {
            $this->toastSuccess("{$pending} vinculación(es) quedaron Pendientes: su director debe aprobarlas porque no firmó el FO-300-01 vigente.");
        }
    }

    /** Inactiva y rechazada se distinguen en amarillo; eliminada en rojo. */
    public function rowStatusClass(mixed $row): string
    {
        if (! $row instanceof ProviderLinkage) {
            return '';
        }

        if ($row->trashed()) {
            return 'table-danger';
        }

        return in_array($row->status, [ProviderLinkageStatus::Inactive, ProviderLinkageStatus::Rejected], true) ? 'table-warning' : '';
    }

    /** Nombre de la ruta del detalle en el módulo del proceso. */
    public function showRoute(): string
    {
        return "{$this->scope()->module()}.show";
    }

    /** Nombre del archivo exportado, ej. "proveedores-commercial". */
    protected function exportFileName(): string
    {
        return 'proveedores-'.$this->scope()->value;
    }

    /**
     * Encabezados de la exportación; Administrativo agrega Criterio de evaluación e Impacto.
     *
     * @return list<string>
     */
    protected function exportHeadings(): array
    {
        return [
            'Tipo de persona', 'Tipo de documento', 'Identificación', 'Nombre o razón social', 'Riesgo', 'PEP',
            'Vinculación', 'Segmento', 'Condición de pago', 'Plazo de pago', 'FO-300-01',
            'Próxima actualización', 'Aprobada', 'Eliminada',
            ...(EvaluationCriterion::requiredFor($this->scope()) ? ['Criterio de evaluación', 'Impacto'] : []),
        ];
    }

    /**
     * Fila exportada en el orden de exportHeadings(). La columna FO-300-01 combina la situación
     * con la versión en trámite, ej. "En trámite (V2 · En verificación)"; sin criterio se exporta
     * "Sin criterio" y el impacto vacío.
     *
     * @return list<mixed>
     */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof ProviderLinkage) {
            return [];
        }

        $provider = $row->provider;
        $open = $provider->openVersion;

        return [
            $provider->person_type->label(), $provider->document_type->value, $provider->identification, $provider->name,
            $provider->risk_level?->label(), $provider->is_pep ? 'Sí' : 'No', $row->status->label(), $row->commercial_segment,
            $row->payment_condition, $row->payment_term,
            $provider->formStatus()->label().($open ? " (V{$open->number} · {$open->status->label()})" : ''),
            $provider->next_update_on?->format('Y-m-d'), $row->approved_at?->format('Y-m-d'), $row->trashed() ? 'Sí' : 'No',
            ...(EvaluationCriterion::requiredFor($this->scope())
                ? [$row->evaluationCriterion->description ?? 'Sin criterio', $row->evaluationCriterion?->impact->label()]
                : []),
        ];
    }

    /**
     * Columnas por las que se puede ordenar: todas las de columns() salvo el criterio.
     *
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        // El criterio es una relación: no se ordena por esa columna.
        return array_values(array_diff(array_keys($this->columns()), ['evaluation_criterion']));
    }

    /**
     * Filtro de la columna FO-300-01 con las mismas reglas de Provider::formStatus(): sin versión
     * vigente es En trámite si tiene una versión abierta (si no, Sin FO-300-01); con versión vigente
     * es Vencido si llegó la fecha de actualización (si no, Vigente). Un valor desconocido no filtra.
     * "Versión abierta" = subconsulta EXISTS sobre provider_versions no eliminadas en un estado
     * de ProviderVersionStatus::open(). Vigente incluye next_update_on nulo. Ej. con hoy 09/12/2026:
     * next_update_on 09/12/2026 → Vencido; 10/12/2026 → Vigente.
     *
     * @param  Builder<ProviderLinkage>  $query
     */
    protected function filterByFormStatus(Builder $query, string $value): void
    {
        $status = ProviderFormStatus::tryFrom($value);

        if ($status === null) {
            return;
        }

        $openVersion = fn ($sub) => $sub->selectRaw('1')->from('provider_versions')
            ->whereColumn('provider_versions.provider_id', 'providers.id')
            ->whereNull('provider_versions.deleted_at')
            ->whereIn('provider_versions.status', ProviderVersionStatus::open());
        $today = today()->toDateString();

        match ($status) {
            ProviderFormStatus::None => $query->whereNull('providers.current_version_id')->whereNotExists($openVersion),
            ProviderFormStatus::InProgress => $query->whereNull('providers.current_version_id')->whereExists($openVersion),
            ProviderFormStatus::Current => $query->whereNotNull('providers.current_version_id')
                ->where(fn (Builder $q) => $q->whereNull('providers.next_update_on')->orWhereDate('providers.next_update_on', '>', $today)),
            ProviderFormStatus::Expired => $query->whereNotNull('providers.current_version_id')
                ->whereDate('providers.next_update_on', '<=', $today),
        };
    }

    /**
     * La columna FO-300-01 se ordena por la situación del formato (ProviderFormStatus, que se
     * calcula): Sin FO-300-01, En trámite, Vigente y Vencido; a igual situación, por nombre.
     * El CASE asigna 0 = Sin FO-300-01, 1 = En trámite, 2 = Vigente, 3 = Vencido (mismas reglas que
     * filterByFormStatus); los estados abiertos y la fecha de hoy van como parámetros enlazados.
     * Las demás columnas se ordenan directo, con providers.name si la columna no es ordenable.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applySort(Builder $query): Builder
    {
        if ($this->sortBy !== 'open_version') {
            return $query->orderBy(in_array($this->sortBy, $this->sortableColumns(), true) ? $this->sortBy : 'providers.name',
                $this->sortDirection === 'desc' ? 'desc' : 'asc');
        }

        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';
        $open = array_map(fn (ProviderVersionStatus $status): string => $status->value, ProviderVersionStatus::open());
        $placeholders = implode(', ', array_fill(0, count($open), '?'));

        return $query->orderByRaw(
            "CASE
                WHEN providers.current_version_id IS NULL THEN
                    CASE WHEN EXISTS (SELECT 1 FROM provider_versions pv WHERE pv.provider_id = providers.id
                        AND pv.deleted_at IS NULL AND pv.status IN ({$placeholders})) THEN 1 ELSE 0 END
                WHEN providers.next_update_on IS NOT NULL AND DATE(providers.next_update_on) <= ? THEN 3
                ELSE 2
            END {$direction}",
            [...$open, today()->toDateString()],
        )->orderBy('providers.name');
    }

    /**
     * Fuente única de verdad: encabezado, filtro y orden de cada columna. Las llaves son columnas
     * reales con su tabla (por el join), salvo open_version y evaluation_criterion, que son
     * calculadas y se filtran con su método 'query'. El criterio solo existe en Administrativo.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function columns(): array
    {
        return [
            'providers.identification' => ['label' => 'Identificación', 'filter' => 'filterIdentification'],
            'providers.name' => ['label' => 'Nombre o razón social', 'width' => 'xl', 'filter' => 'filterName', 'hideable' => false],
            'providers.person_type' => ['label' => 'Persona', 'filter' => 'filterPersonType', 'type' => 'select', 'options' => PersonType::options()],
            'providers.risk_level' => ['label' => 'Riesgo', 'filter' => 'filterRisk', 'type' => 'select', 'options' => RiskLevel::options()],
            'provider_linkages.status' => ['label' => 'Vinculación', 'filter' => 'filterStatus', 'type' => 'select', 'options' => ProviderLinkageStatus::options()],
            'open_version' => ['label' => 'FO-300-01', 'filter' => 'filterFormStatus', 'type' => 'select',
                'options' => ProviderFormStatus::options(), 'query' => 'filterByFormStatus'],
            'provider_linkages.payment_condition' => ['label' => 'Condición de pago', 'width' => 'sm', 'filter' => null],
            'providers.next_update_on' => ['label' => 'Próx. actualización', 'filter' => null],
            ...(EvaluationCriterion::requiredFor($this->scope()) ? [
                'evaluation_criterion' => ['label' => 'Criterio de evaluación', 'width' => 'lg', 'filter' => 'filterCriterion', 'query' => 'filterByCriterion'],
            ] : []),
        ];
    }

    /**
     * Filtro de la columna Criterio de evaluación: descripción del FO-400-37, o "sin" para los que no lo tienen.
     * "sin" se compara sin mayúsculas ni espacios; cualquier otro texto busca por coincidencia parcial (LIKE).
     *
     * @param  Builder<ProviderLinkage>  $query
     */
    public function filterByCriterion(Builder $query, string $value): void
    {
        mb_strtolower(trim($value)) === 'sin'
            ? $query->whereNull('provider_linkages.evaluation_criterion_id')
            : $query->whereHas('evaluationCriterion', fn (Builder $criterion) => $criterion->where('description', 'like', '%'.addcslashes($value, '%_\\').'%'));
    }

    /** Tipo de proveedor para la vista común. */
    public function providerScope(): ProviderScope
    {
        return $this->scope();
    }
}
