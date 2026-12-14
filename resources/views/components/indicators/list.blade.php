{{--
    Lista de acción de las pantallas de indicadores: tarjeta con título, cantidad total y una tabla corta (slot con las
    filas <tr>). Sin filas muestra el texto empty. href = pantalla con el listado completo.
--}}
@props(['title', 'icon' => 'bi-list-check', 'headings' => [], 'empty' => 'Nada pendiente.', 'count' => null, 'href' => null, 'rows' => 0])

<div {{ $attributes->class(['card h-100 mb-0 indicators-list']) }}>
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
            <h6 class="mb-0"><i class="bi {{ $icon }}" aria-hidden="true"></i> {{ $title }}
                @if ($count !== null)<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">{{ number_format($count, 0, ',', '.') }}</span>@endif
            </h6>
            @if ($href)
                <a href="{{ $href }}" wire:navigate class="small text-nowrap">Ver todo <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            @endif
        </div>
        @if ($rows > 0)
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>{{ $slot }}</tbody>
                </table>
            </div>
        @else
            <p class="indicators-empty"><i class="bi bi-check2-circle" aria-hidden="true"></i> {{ $empty }}</p>
        @endif
    </div>
</div>
