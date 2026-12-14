<?php

declare(strict_types=1);

namespace App\Livewire\Providers;

use App\Enums\PersonType;
use App\Enums\ProviderFormStatus;
use App\Enums\ProviderInvitationStatus;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Enums\RiskLevel;
use App\Exports\ReportWorkbook;
use App\Livewire\Concerns\FiltersArrayRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Models\ProviderLinkage;
use App\Support\Reports\ProviderInformationReport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Exports\ReportSheet;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reportes → Proveedores {proceso}: información completa (2026-12-14). Una tabla con todos los datos de los
 * proveedores del proceso, filtros en los encabezados, columnas ocultables y exportación a Excel (hoja principal con
 * lo filtrado, más hojas de contactos y accionistas de esos mismos proveedores).
 *
 * Lo extienden las páginas SFC de cada módulo (Administrative y Shopping), que fijan scope(). Permiso: read del
 * proceso (viewAny). Las columnas sensibles solo aparecen con viewSensitiveReport (process u oficial de cumplimiento).
 * Las filas se arman en memoria (ProviderInformationReport) y se filtran con FiltersArrayRows.
 *
 * @property-read bool $withSensitive
 * @property-read list<array<string, mixed>> $reportRows
 * @property-read LengthAwarePaginator<int, array<string, mixed>> $paginator
 */
abstract class ProviderReport extends Component
{
    use FiltersArrayRows, HasAuthScopedSession, HasColumnFilters, HasColumnVisibility, HasSortableColumns, WithPagination;

    // Proceso como texto para las claves de sesión (se fija en boot()).
    public string $scopeKey = '';

    /** @var array<string, string> filtros por columna (llave = columna) */
    #[Session(key: 'reports.providers.filters-{scopeKey}-{authId}')]
    public array $filters = [];

    #[Session(key: 'reports.providers.perPage-{scopeKey}-{authId}')]
    public int $perPage = 25;

    /** @var list<string> */
    #[Session(key: 'reports.providers.hiddenColumns-{scopeKey}-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'reports.providers.sortBy-{scopeKey}-{authId}')]
    public string $sortBy = 'name';

    #[Session(key: 'reports.providers.sortDirection-{scopeKey}-{authId}')]
    public string $sortDirection = 'asc';

    /** Proceso del reporte. */
    abstract protected function scope(): ProviderScope;

    /** Nombre de la ruta del reporte (paginación). */
    abstract protected function reportRoute(): string;

    public function boot(): void
    {
        $this->scopeKey = $this->scope()->value;
    }

    /** Exige el permiso read del proceso. */
    public function mount(): void
    {
        Gate::authorize('viewAny', [ProviderLinkage::class, $this->scope()]);
    }

    /** Proceso para la vista común. */
    public function providerScope(): ProviderScope
    {
        return $this->scope();
    }

    /** El usuario ve las columnas sensibles del proceso. */
    #[Computed]
    public function withSensitive(): bool
    {
        return Gate::allows('viewSensitiveReport', [ProviderLinkage::class, $this->scope()]);
    }

    /** @return list<array<string, mixed>> */
    #[Computed]
    public function reportRows(): array
    {
        return app(ProviderInformationReport::class)->rows($this->scope(), $this->withSensitive);
    }

    protected function allReportRows(): array
    {
        return $this->reportRows;
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    #[Computed]
    public function paginator(): LengthAwarePaginator
    {
        return $this->paginateReportRows($this->filteredReportRows(), route($this->reportRoute()));
    }

    /** "Limpiar": quita todos los filtros. */
    public function resetFilters(): void
    {
        $this->filters = [];
        $this->resetPage();
    }

    /** Ruta del detalle del proveedor en el módulo del proceso. */
    public function showRoute(): string
    {
        return "{$this->scope()->module()}.show";
    }

    /**
     * Descarga el Excel con las filas filtradas y ordenadas (todas las columnas, también las ocultas) y las hojas de
     * contactos y accionistas de esos proveedores.
     */
    public function export(): BinaryFileResponse
    {
        Gate::authorize('viewAny', [ProviderLinkage::class, $this->scope()]);

        $columns = $this->columns();
        $rows = $this->filteredReportRows();
        $ids = array_map(fn (array $row): int => (int) $row['linkage_id'], $rows);
        $report = app(ProviderInformationReport::class);
        $label = $this->scope()->pluralLabel();

        return Excel::download(new ReportWorkbook([
            new ReportSheet('Proveedores', "Proveedores {$label} · información completa · ".now()->format('Y-m-d'),
                array_column($columns, 'label'),
                array_map(fn (array $row): array => array_map(fn (string $key): mixed => $row[$key] ?? null, array_keys($columns)), $rows)),
            new ReportSheet('Contactos', "Contactos de los proveedores {$label}", ProviderInformationReport::contactHeadings(),
                $report->contactRows($this->scope(), $ids)),
            new ReportSheet('Accionistas', "Accionistas de los proveedores {$label}", ProviderInformationReport::shareholderHeadings(),
                $report->shareholderRows($this->scope(), $ids)),
        ]), 'proveedores-'.$this->scope()->value.'-informacion-'.now()->format('Y-m-d_His').'.xlsx');
    }

    /**
     * Columnas de la tabla y del Excel. Las de texto filtran por "contiene"; las de lista, por valor exacto (con los
     * valores presentes en el reporte). Las cifras no tienen filtro.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function columns(): array
    {
        $text = fn (string $label, ?string $width = null, array $extra = []): array => ['label' => $label, 'width' => $width, 'filter' => null, ...$extra];
        $columns = [
            'identification' => ['label' => 'Identificación', 'filter' => 'filters.identification'],
            'name' => ['label' => 'Nombre o razón social', 'width' => 'xl', 'filter' => 'filters.name', 'hideable' => false],
            'person_type' => ['label' => 'Persona', 'filter' => 'filters.person_type', 'type' => 'select', 'options' => $this->labelOptions(array_map(fn (PersonType $case): string => $case->label(), PersonType::cases()))],
            'linkage_status' => ['label' => 'Vinculación', 'filter' => 'filters.linkage_status', 'type' => 'select', 'options' => $this->labelOptions(array_map(fn (ProviderLinkageStatus $case): string => $case->label(), ProviderLinkageStatus::cases()))],
            'form_status' => ['label' => 'FO-300-01', 'filter' => 'filters.form_status', 'type' => 'select', 'options' => $this->labelOptions(array_map(fn (ProviderFormStatus $case): string => $case->label(), ProviderFormStatus::cases()))],
            'form_year' => ['label' => 'Año del formato', 'filter' => 'filters.form_year', 'type' => 'select', 'options' => $this->rowOptions('form_year')],
            'approved_on' => ['label' => 'Aprobado', 'filter' => 'filters.approved_on'],
            'next_update_on' => ['label' => 'Próx. actualización', 'filter' => 'filters.next_update_on'],
            'risk' => ['label' => 'Riesgo', 'filter' => 'filters.risk', 'type' => 'select', 'options' => $this->labelOptions(array_map(fn (RiskLevel $case): string => $case->label(), RiskLevel::cases()))],
            'pep' => ['label' => 'PEP', 'filter' => 'filters.pep', 'type' => 'select', 'options' => ['Sí' => 'Sí', 'No' => 'No']],
            ...($this->scope() === ProviderScope::Commercial ? [
                'segment' => ['label' => 'Segmento', 'filter' => 'filters.segment', 'type' => 'select', 'options' => $this->rowOptions('segment')],
            ] : []),
            ...(EvaluationCriterion::requiredFor($this->scope()) ? [
                'criterion' => ['label' => 'Criterio de evaluación', 'width' => 'lg', 'filter' => 'filters.criterion'],
                'impact' => ['label' => 'Impacto', 'filter' => 'filters.impact', 'type' => 'select', 'options' => $this->labelOptions(array_map(fn (ProviderImpact $case): string => $case->label(), ProviderImpact::cases()))],
            ] : []),
            'payment_condition' => ['label' => 'Condición de pago', 'filter' => 'filters.payment_condition', 'type' => 'select', 'options' => $this->rowOptions('payment_condition')],
            'payment_term' => ['label' => 'Plazo de pago', 'filter' => 'filters.payment_term'],
            'department' => ['label' => 'Departamento', 'filter' => 'filters.department', 'type' => 'select', 'options' => $this->rowOptions('department')],
            'municipality' => ['label' => 'Municipio', 'filter' => 'filters.municipality'],
            'address' => ['label' => 'Dirección', 'width' => 'md', 'filter' => 'filters.address'],
            'phone' => ['label' => 'Teléfono', 'filter' => 'filters.phone'],
            'email' => ['label' => 'Correo', 'width' => 'md', 'filter' => 'filters.email'],
            'legal_representative' => ['label' => 'Representante legal', 'width' => 'md', 'filter' => 'filters.legal_representative', 'search' => ['legal_representative_identification']],
            'legal_representative_identification' => ['label' => 'Identificación RL', 'filter' => 'filters.legal_representative_identification'],
            'economic_activity' => ['label' => 'Actividad económica (CIIU)', 'width' => 'lg', 'filter' => 'filters.economic_activity'],
            'tax_regime' => ['label' => 'Régimen tributario', 'filter' => 'filters.tax_regime', 'type' => 'select', 'options' => $this->rowOptions('tax_regime')],
            'company_type' => ['label' => 'Tipo de empresa', 'filter' => 'filters.company_type', 'type' => 'select', 'options' => $this->rowOptions('company_type')],
            'contact_sales_manager' => ['label' => 'Jefe comercial', 'width' => 'lg', 'filter' => 'filters.contact_sales_manager'],
            'contact_sales_representative' => ['label' => 'Representante de ventas', 'width' => 'lg', 'filter' => 'filters.contact_sales_representative'],
            'contact_billing' => ['label' => 'Facturación', 'width' => 'lg', 'filter' => 'filters.contact_billing'],
            'contact_collections' => ['label' => 'Cartera', 'width' => 'lg', 'filter' => 'filters.contact_collections'],
            'contact_technical_director' => ['label' => 'Dirección técnica', 'width' => 'lg', 'filter' => 'filters.contact_technical_director'],
            'shareholders' => ['label' => 'Accionistas', 'width' => 'xl', 'filter' => 'filters.shareholders'],
            'documents' => ['label' => 'Anexos', 'width' => 'xl', 'filter' => 'filters.documents'],
            'documents_expired' => ['label' => 'Anexo vencido', 'filter' => 'filters.documents_expired', 'type' => 'select', 'options' => ['Sí' => 'Sí', 'No' => 'No']],
            'invitation' => ['label' => 'Enlace del proveedor', 'filter' => 'filters.invitation', 'type' => 'select', 'options' => $this->labelOptions(array_map(fn (ProviderInvitationStatus $case): string => $case->label(), ProviderInvitationStatus::cases()))],
        ];

        if (! $this->withSensitive) {
            return $columns;
        }

        return [
            ...$columns,
            'monthly_income' => $text('Ingresos mensuales', null, ['money' => true]),
            'other_income' => $text('Otros ingresos', null, ['money' => true]),
            'total_assets' => $text('Activos', null, ['money' => true]),
            'total_liabilities' => $text('Pasivos', null, ['money' => true]),
            'total_equity' => $text('Patrimonio', null, ['money' => true]),
            'pep_detail' => ['label' => 'Detalle PEP', 'width' => 'lg', 'filter' => 'filters.pep_detail'],
            'protection_groups' => ['label' => 'Grupo de protección', 'width' => 'md', 'filter' => 'filters.protection_groups'],
        ];
    }

    /**
     * Opciones etiqueta => etiqueta de un enum (las filas guardan la etiqueta, no el valor).
     *
     * @param  list<string>  $labels
     * @return array<string, string>
     */
    private function labelOptions(array $labels): array
    {
        return array_combine($labels, $labels);
    }
}
