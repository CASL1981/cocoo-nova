{{--
    Indicador de las pantallas de indicadores (menú Home): ícono, cifra, nombre y nota opcional. Con href toda la
    tarjeta enlaza al detalle. tone = color del tema (primary, success, warning, danger, info, dark, secondary).
    change = variación % frente al período anterior (null = sin base); lower-is-better invierte el color
    (ej. días promedio de envío: bajar es bueno); neutral = sin color (ej. valor comprado).
--}}
@props(['label', 'value', 'icon', 'tone' => 'primary', 'hint' => null, 'href' => null, 'change' => null, 'compare' => null, 'lowerIsBetter' => false, 'neutral' => false, 'showChange' => false])

@php
    $tag = $href ? 'a' : 'div';
    $good = ! $neutral && $change !== null && ($lowerIsBetter ? $change < 0 : $change > 0);
    $bad = ! $neutral && $change !== null && ($lowerIsBetter ? $change > 0 : $change < 0);
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif {{ $attributes->class(['card dashboard-kpi h-100 mb-0', 'is-link' => $href]) }}>
    <span class="dashboard-kpi-icon text-{{ $tone }} bg-{{ $tone }}-subtle"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
    <span class="dashboard-kpi-body">
        <span class="dashboard-kpi-value">{{ $value }}</span>
        <span class="dashboard-kpi-label">{{ $label }}</span>
        @if ($showChange)
            <span @class(['dashboard-kpi-change', 'text-success' => $good, 'text-danger' => $bad, 'text-body-secondary' => ! $good && ! $bad])
                  title="{{ $compare }}">
                @if ($change === null)
                    — sin base de comparación
                @else
                    <i class="bi {{ $change > 0 ? 'bi-caret-up-fill' : ($change < 0 ? 'bi-caret-down-fill' : 'bi-dash') }}" aria-hidden="true"></i>
                    {{ $change > 0 ? '+' : '' }}{{ $change }} % <span class="text-body-secondary">{{ $compare }}</span>
                @endif
            </span>
        @endif
        @if ($hint)
            <span class="dashboard-kpi-hint">{{ $hint }}</span>
        @endif
    </span>
</{{ $tag }}>
