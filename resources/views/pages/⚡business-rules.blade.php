<?php

use App\Support\BusinessRulesSummary;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Reglas de negocio (2026-12-16): resumen de solo consulta de la configuración que decide quién registra, verifica,
 * aprueba y recibe avisos en los procesos (FO-300-01, requisiciones, órdenes de compra), días hábiles y accesos, con
 * las alertas de lo que falta configurar. Solo el rol Administrador (Gate view-business-rules). No edita: cada
 * bloque enlaza a la pantalla donde se cambia. Datos en App\Support\BusinessRulesSummary.
 */
new #[Layout('layouts.app')] #[Title('Reglas de negocio')] class extends Component
{
    public function mount(): void
    {
        Gate::authorize('view-business-rules');
    }

    /** @return list<array{key: string, title: string, icon: string, route: string, link_label: string, rules: list<array{label: string, lines: list<string>, hint?: string}>}> */
    #[Computed]
    public function sections(): array
    {
        return app(BusinessRulesSummary::class)->sections();
    }

    /** @return list<array{message: string, route: string}> */
    #[Computed]
    public function alerts(): array
    {
        return app(BusinessRulesSummary::class)->alerts();
    }
};
?>

<div class="business-rules">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <h3 class="mb-1"><i class="bi bi-sliders text-primary" aria-hidden="true"></i> Reglas de negocio</h3>
            <p class="mb-0 text-body-secondary">Resumen de la configuración vigente: quién registra, verifica, aprueba y recibe avisos. Para cambiar un valor usa el enlace de cada bloque.</p>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="$refresh" id="business-rules-refresh">
            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Actualizar
        </button>
    </div>

    <section class="card business-rules-alerts mb-4" id="business-rules-alerts">
        <div class="card-body">
            @if ($this->alerts === [])
                <p class="mb-0 text-success"><i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i> No hay alertas: la configuración necesaria está completa.</p>
            @else
                <h6 class="text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i> Alertas de configuración ({{ count($this->alerts) }})</h6>
                <ul class="mb-0">
                    @foreach ($this->alerts as $alert)
                        <li>{{ $alert['message'] }} <a href="{{ route($alert['route']) }}" wire:navigate>Corregir</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <div class="row g-4">
        @foreach ($this->sections as $section)
            <div class="col-12 col-xl-6" wire:key="rules-{{ $section['key'] }}">
                <section class="card h-100 business-rules-section" id="business-rules-{{ $section['key'] }}">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2">
                        <h5 class="mb-0"><i class="bi {{ $section['icon'] }} text-primary me-1" aria-hidden="true"></i> {{ $section['title'] }}</h5>
                        <a href="{{ route($section['route']) }}" wire:navigate class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-pencil-square" aria-hidden="true"></i> Cambiar en {{ $section['link_label'] }}
                        </a>
                    </div>
                    <div class="card-body">
                        <dl class="business-rules-list mb-0">
                            @foreach ($section['rules'] as $rule)
                                <div class="business-rules-item">
                                    <dt>{{ $rule['label'] }}</dt>
                                    <dd>
                                        @forelse ($rule['lines'] as $line)
                                            <span class="d-block">{{ $line }}</span>
                                        @empty
                                            <span class="text-danger"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Sin configurar</span>
                                        @endforelse
                                        @isset($rule['hint'])
                                            <small class="d-block text-body-secondary">{{ $rule['hint'] }}</small>
                                        @endisset
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                </section>
            </div>
        @endforeach
    </div>
</div>
