{{--
    Tarjeta con un gráfico de ApexCharts (componente Alpine kpiChart de resources/js/app.js). options = opciones de
    ApexCharts armadas en el servidor; el wire:key incluye su huella para crear un gráfico nuevo cuando cambian.
    Sin datos (todas las cifras en cero) muestra el texto empty en vez del gráfico.
--}}
@props(['title', 'subtitle' => null, 'options', 'id', 'empty' => 'Sin datos en el período.'])

@php
    $values = collect($options['series'] ?? [])->flatMap(fn ($serie) => is_array($serie) ? ($serie['data'] ?? []) : [$serie]);
@endphp
<div {{ $attributes->class(['card h-100 mb-0']) }}>
    <div class="card-body">
        <h6 class="mb-1">{{ $title }}</h6>
        @if ($subtitle)
            <p class="small text-body-secondary mb-0">{{ $subtitle }}</p>
        @endif
        @if ($values->sum() > 0)
            <div wire:key="{{ $id }}-{{ md5(json_encode($options)) }}" wire:ignore x-data="kpiChart(@js($options))" id="{{ $id }}"></div>
        @else
            <p class="indicators-empty" id="{{ $id }}">{{ $empty }}</p>
        @endif
    </div>
</div>
