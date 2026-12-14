{{--
    Encabezado de las pantallas de indicadores: título del proceso y selector de período (común a las tres pantallas).
    Variables: $title, $icon, $description.
--}}
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <h3 class="mb-1"><i class="bi {{ $icon }} text-primary" aria-hidden="true"></i> {{ $title }}</h3>
        <p class="mb-0 text-body-secondary">{{ $description }}</p>
    </div>
    <div class="d-flex align-items-center gap-2" id="indicators-period">
        <span class="small text-body-secondary text-nowrap">Período</span>
        <select class="form-select form-select-sm" wire:model.live="month" aria-label="Mes" id="indicators-month">
            @foreach ($this->months() as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
        <select class="form-select form-select-sm" wire:model.live="year" aria-label="Año" id="indicators-year">
            @foreach ($this->years() as $value)
                <option value="{{ $value }}">{{ $value }}</option>
            @endforeach
        </select>
    </div>
</div>
