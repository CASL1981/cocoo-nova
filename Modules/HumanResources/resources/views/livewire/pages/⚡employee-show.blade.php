<?php

use App\Models\GeographicLocation;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;

/**
 * Talento Humano → Hoja de vida de un empleado (ruta employees.show, /human-resources/employees/{employee}; fase 2).
 * Encabezado con el resumen del empleado y pestañas: Grupo familiar, Experiencia laboral, Información académica,
 * Evaluaciones (con employee-evaluations-read; fase 3) y, con employees-process, Datos demográficos. Cada pestaña es un listado estándar de las líneas de este empleado
 * (componentes de Modules\HumanResources\App\Livewire\Resume). La de un empleado inactivo solo se consulta (RN-04).
 *
 * @property-read Employee $employee
 */
new #[Layout('layouts.app')] #[Title('Hoja de vida')] class extends Component
{
    /** Pestañas en orden => [etiqueta, ícono]. */
    private const TABS = [
        'family' => ['Grupo familiar', 'bi-people'],
        'experience' => ['Experiencia laboral', 'bi-briefcase'],
        'academic' => ['Información académica', 'bi-mortarboard'],
        'evaluations' => ['Evaluaciones', 'bi-clipboard-check'],
        'demographics' => ['Datos demográficos', 'bi-shield-check'],
    ];

    #[Locked]
    public int $employeeId;

    // Pestaña abierta (en la URL para poder volver a ella).
    #[Url]
    public string $tab = 'family';

    public function mount(Employee $employee): void
    {
        Gate::authorize('view', $employee);
        $this->employeeId = $employee->id;

        if (! array_key_exists($this->tab, $this->tabs())) {
            $this->tab = 'family';
        }
    }

    #[Computed]
    public function employee(): Employee
    {
        return Employee::query()->with([
            'position:id,name,process_id', 'position.process:id,name', 'servicePoint:id,code,name', 'user:id,email',
            'residenceMunicipality.parent', 'birthMunicipality.parent', 'expeditionMunicipality.parent', 'activeContract',
        ])->findOrFail($this->employeeId);
    }

    /** @return array<string, array{0: string, 1: string}> Pestañas visibles (Evaluaciones con su permiso; Datos demográficos solo con viewSensitive). */
    public function tabs(): array
    {
        $hidden = [
            'evaluations' => ! Gate::allows('viewAny', Evaluation::class),
            'demographics' => ! Gate::allows('viewSensitive', Employee::class),
        ];

        return array_diff_key(self::TABS, array_filter($hidden));
    }

    public function selectTab(string $tab): void
    {
        if (array_key_exists($tab, $this->tabs())) {
            $this->tab = $tab;
        }
    }

    #[On('employee-saved')]
    public function refreshEmployee(): void
    {
        unset($this->employee);
    }

    /** Ciudad con su departamento: "Montería (Córdoba)". */
    public function place(?GeographicLocation $city): ?string
    {
        return $city === null ? null : $city->name.($city->parent ? " ({$city->parent->name})" : '');
    }
};
?>

@php($employee = $this->employee)

<div>
    <x-document.header :title="$employee->fullName()" icon="bi-person-vcard"
                       :subtitle="$employee->document_type->value.' '.$employee->identification.' · '.($employee->position?->name ?? 'Sin cargo')"
                       :status="$employee->status->label()" :status-class="$employee->status->badgeClass()" :back="route('employees.index')">
        <x-slot:actions>
            @can('update', $employee)
                <button type="button" class="btn btn-sm btn-outline-primary" id="employee-show-edit"
                        wire:click="$dispatch('open-employee-edit', { employeeId: {{ $employee->id }} })">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i> Editar datos
                </button>
            @endcan
        </x-slot:actions>

        <x-document.section title="Contacto" icon="bi-telephone">
            <x-document.field label="Correo personal" :value="$employee->email" />
            <x-document.field label="Correo de ingreso" :value="$employee->user?->email" />
            <x-document.field label="Celular" :value="$employee->mobile_phone" />
            <x-document.field label="Emergencia" :value="$employee->emergency_phone" />
            <x-document.field label="Residencia" :value="$this->place($employee->residenceMunicipality)" />
            <x-document.field label="Dirección" :value="$employee->address" />
        </x-document.section>

        <x-document.section title="Datos personales" icon="bi-person">
            <x-document.field label="Nacimiento" :value="$employee->birth_date?->format('d/m/Y')" />
            <x-document.field label="Lugar de nacimiento" :value="$this->place($employee->birthMunicipality)" />
            <x-document.field label="Sexo" :value="$employee->gender?->label()" />
            <x-document.field label="Grupo sanguíneo" :value="$employee->blood_type?->label()" />
            <x-document.field label="Estado civil" :value="$employee->marital_status" />
            <x-document.field label="Hijos" :value="(string) $employee->children_count" />
        </x-document.section>

        <x-document.section title="Servicio militar" icon="bi-shield">
            <x-document.field label="Libreta" :value="$employee->military_card_number" />
            <x-document.field label="Clase" :value="$employee->military_card_class?->label()" />
            <x-document.field label="Distrito" :value="$employee->military_district" />
        </x-document.section>

        <x-document.section title="Laboral" icon="bi-briefcase">
            <x-document.field label="Cargo" :value="$employee->position?->name" />
            <x-document.field label="Proceso" :value="$employee->position?->process?->name" />
            <x-document.field label="Sede" :value="$employee->servicePoint ? $employee->servicePoint->code.' · '.$employee->servicePoint->name : null" />
            @can('viewAny', Contract::class)
                <x-document.field label="Contrato activo" id="employee-show-contract">
                    @if ($employee->activeContract)
                        <a href="{{ route('employee-contracts.show', $employee->activeContract) }}" wire:navigate class="link-body-emphasis">
                            {{ $employee->activeContract->contract_type->label() }} · desde {{ $employee->activeContract->hiring_date->format('d/m/Y') }}</a>
                    @else
                        <span class="text-body-secondary">Sin contrato activo</span>
                    @endif
                </x-document.field>
            @endcan
        </x-document.section>
    </x-document.header>

    <div class="card mt-4">
        <div class="card-header pb-0">
            <ul class="nav nav-tabs card-header-tabs employee-resume-tabs" role="tablist" id="employee-resume-tabs">
                @foreach ($this->tabs() as $key => [$label, $icon])
                    <li class="nav-item" role="presentation">
                        <button type="button" role="tab" id="employee-tab-{{ $key }}" wire:click="selectTab('{{ $key }}')"
                                class="nav-link {{ $tab === $key ? 'active' : '' }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}">
                            <i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="card-body">
            @switch($tab)
                @case('experience')
                    <livewire:humanresources::resume.work-experience-list :employee-id="$employeeId" :key="'experience-'.$employeeId" />
                    @break
                @case('academic')
                    <livewire:humanresources::resume.academic-record-list :employee-id="$employeeId" :key="'academic-'.$employeeId" />
                    @break
                @case('evaluations')
                    <livewire:humanresources::resume.evaluation-list :employee-id="$employeeId" :key="'evaluations-'.$employeeId" />
                    @break
                @case('demographics')
                    <livewire:humanresources::resume.employee-demographics-panel :employee-id="$employeeId" :key="'demographics-'.$employeeId" />
                    @break
                @default
                    <livewire:humanresources::resume.family-member-list :employee-id="$employeeId" :key="'family-'.$employeeId" />
            @endswitch
        </div>
    </div>

    <livewire:humanresources::employees.employee-form-modal />
</div>
