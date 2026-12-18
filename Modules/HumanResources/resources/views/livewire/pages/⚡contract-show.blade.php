<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Support\ContractPdf;
use Modules\HumanResources\App\Support\NoveltyEntryPdf;
use App\Livewire\Concerns\Notifies;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Talento Humano → Detalle del contrato (ruta employee-contracts.show, por uuid; RN-07): datos del contrato, del
 * empleado y del retiro; editar, terminar, reabrir y descargar el PDF según su tipo. El salario y el PDF solo con
 * employees-process. Debajo, la seguridad social y las novedades (ContractNoveltyList, fase 5) y el PDF de la novedad
 * de ingreso.
 */
new #[Layout('layouts.app')] #[Title('Contrato')] class extends Component
{
    use Notifies;

    #[Locked]
    public int $contractId;

    public function mount(Contract $contract): void
    {
        Gate::authorize('view', $contract);
        $this->contractId = $contract->id;
    }

    #[Computed]
    public function contract(): Contract
    {
        return Contract::query()->with(['employee:id,status', 'servicePoint:id,code,name', 'workMunicipality.parent'])->findOrFail($this->contractId);
    }

    #[On('contract-saved')]
    public function refreshContract(): void
    {
        unset($this->contract);
    }

    public function reopen(ContractWorkflow $workflow): void
    {
        $contract = $this->contract;
        Gate::authorize('reopen', $contract);

        try {
            $workflow->reopen($contract);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first() ?? 'No se pudo reabrir el contrato.');

            return;
        }

        unset($this->contract);
        $this->toastSuccess('Contrato reabierto');
    }

    /** PDF del contrato según su tipo (carta vertical). Muestra el salario: exige employees-process. */
    public function downloadPdf(): StreamedResponse
    {
        $contract = $this->contract;
        Gate::authorize('downloadPdf', $contract);

        return response()->streamDownload(fn () => print ContractPdf::render($contract), ContractPdf::fileName($contract), ['Content-Type' => 'application/pdf']);
    }

    /** PDF de la novedad de ingreso (empleado, contrato y seguridad social del ingreso). Muestra el salario: employees-process. */
    public function downloadEntryPdf(): StreamedResponse
    {
        $contract = $this->contract;
        Gate::authorize('downloadPdf', $contract);

        return response()->streamDownload(fn () => print NoveltyEntryPdf::render($contract), NoveltyEntryPdf::fileName($contract), ['Content-Type' => 'application/pdf']);
    }
};
?>

@php($contract = $this->contract)

<div>
    <x-document.header :title="$contract->full_name" icon="bi-file-earmark-text"
                       :subtitle="'Contrato · '.$contract->contract_type->label()"
                       :status="$contract->status->label()" :status-class="$contract->status->badgeClass()" :back="route('employee-contracts.index')">
        <x-slot:actions>
            @can('update', $contract)
                <button type="button" class="btn btn-sm btn-outline-primary" id="contract-show-edit"
                        wire:click="$dispatch('open-contract-edit', { contractId: {{ $contract->id }} })">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i> Editar
                </button>
            @endcan
            @can('terminate', $contract)
                <button type="button" class="btn btn-sm btn-outline-danger" id="contract-show-terminate"
                        wire:click="$dispatch('open-contract-terminate', { contractId: {{ $contract->id }} })">
                    <i class="bi bi-door-closed" aria-hidden="true"></i> Terminar
                </button>
            @endcan
            @can('reopen', $contract)
                <button type="button" class="btn btn-sm btn-outline-secondary" id="contract-show-reopen"
                        x-on:click="confirmAction({ title: '¿Reabrir el contrato?', text: 'Vuelve a Activo y se borran la fecha y el motivo del retiro.', confirmButtonText: 'Reabrir' }).then(() => $wire.reopen()).catch(() => {})">
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reabrir
                </button>
            @endcan
            @can('downloadPdf', $contract)
                <button type="button" class="btn btn-sm btn-outline-secondary" id="contract-show-pdf" wire:click="downloadPdf">
                    <i class="bi bi-filetype-pdf" aria-hidden="true"></i> PDF del contrato
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="contract-show-entry-pdf" wire:click="downloadEntryPdf">
                    <i class="bi bi-filetype-pdf" aria-hidden="true"></i> Novedad de ingreso
                </button>
            @endcan
        </x-slot:actions>

        <x-document.section title="Empleado" icon="bi-person-vcard">
            <x-document.field label="Identificación" :value="$contract->identification" />
            <x-document.field label="Nombre">
                <a href="{{ route('employees.show', $contract->employee_id) }}" wire:navigate class="link-body-emphasis">{{ $contract->full_name }}</a>
            </x-document.field>
        </x-document.section>

        <x-document.section title="Contrato" icon="bi-file-earmark-text">
            <x-document.field label="Tipo" :value="$contract->contract_type->label()" />
            <x-document.field label="Ingreso" :value="$contract->hiring_date->format('d/m/Y')" />
            <x-document.field label="Terminación pactada" :value="$contract->end_date?->format('d/m/Y')" />
            <x-document.field label="Duración" :value="$contract->termLabel()" />
            <x-document.field label="Período de prueba" :value="$contract->probation_days ? $contract->probation_days.' días' : null" />
            <x-document.field label="Labor contratada" :value="$contract->job" />
        </x-document.section>

        <x-document.section title="Cargo y lugar" icon="bi-geo-alt">
            <x-document.field label="Cargo" :value="$contract->position_name" />
            <x-document.field label="Sede" :value="$contract->servicePoint->code.' · '.$contract->servicePoint->name" />
            <x-document.field label="Ciudad" :value="$contract->workMunicipality->name.($contract->workMunicipality->parent ? ' ('.$contract->workMunicipality->parent->name.')' : '')" />
            <x-document.field label="Jornada" :value="$contract->work_schedule" />
        </x-document.section>

        <x-document.section title="Condiciones" icon="bi-cash-coin">
            @can('viewSalary', Contract::class)
                <x-document.field label="Salario mensual" :value="'$ '.number_format($contract->salary, 0, ',', '.')" />
            @endcan
            <x-document.field label="Observaciones" :value="$contract->observations" />
        </x-document.section>

        @unless ($contract->isActive())
            <x-document.section title="Retiro" icon="bi-door-closed">
                <x-document.field label="Fecha de retiro" :value="$contract->retired_on?->format('d/m/Y')" />
                <x-document.field label="Motivo" :value="$contract->retirement_reason" />
            </x-document.section>
        @endunless
    </x-document.header>

    @can('viewAny', \Modules\HumanResources\App\Models\ContractNovelty::class)
        <section class="card mt-3" id="contract-novelties">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="bi bi-shield-plus" aria-hidden="true"></i>
                <h2 class="h6 mb-0">Seguridad social y novedades</h2>
            </div>
            <div class="card-body">
                <livewire:humanresources::contracts.contract-novelty-list :contract-id="$contract->id" :key="'contract-novelties-'.$contract->id" />
            </div>
        </section>
    @endcan

    <livewire:humanresources::contracts.contract-form-modal />
    <livewire:humanresources::contracts.contract-terminate-modal />
</div>
