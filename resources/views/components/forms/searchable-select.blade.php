{{--
    Select con buscador, simple o múltiple, con la misma API de forms.select (name, label, options,
    placeholder, required, hint, id, model-modifier). Filtra en el navegador (sin tildes ni mayúsculas)
    y se maneja con el teclado: ↑/↓, Enter y Esc. Componente Alpine searchableSelect (resources/js/app.js),
    enlazado a Livewire con $wire.$entangle: no hay DOM de terceros que choque con Livewire.

    Para listas cortas o medianas que ya están en el servidor (países, departamentos, ciudades, opciones
    de Características). Para catálogos grandes que se consultan al escribir (productos, CIIU, usuarios)
    se sigue usando forms.search-select.

    Selects dependientes (ej. ciudades del departamento): al cambiar las opciones cambia el wire:key y
    el componente se vuelve a crear con la lista nueva.

    Múltiple: el valor es un arreglo de textos; lo elegido se muestra como etiquetas que se pueden quitar.
    La lista queda abierta al marcar y se cierra con "Listo", Esc, Tab o un clic afuera.

    El clic afuera se escucha en fase de captura (.capture): x-modal detiene la propagación de los
    clics en .modal-content y sin captura nunca llegaría a document (la lista no se cerraría).
--}}
@props([
    'name',                   // Propiedad Livewire (wire:model) y clave del error de validación.
    'options' => [],          // [valor => etiqueta] (array o Collection), en el orden en que se muestran.
    'label' => null,
    'placeholder' => 'Seleccione',
    'searchPlaceholder' => 'Buscar…',
    'required' => false,      // Solo visual (asterisco); la validación vive en el servidor.
    'hint' => null,
    'id' => null,
    'modelModifier' => null,  // 'live' cuando el valor cambia otros campos del formulario.
    'multiple' => false,
])

@php
    $id = $id ?? str_replace('.', '-', $name);
    // Lista ordenada [{value, label}]: un objeto JS reordenaría las llaves numéricas.
    $list = collect($options)->map(fn ($text, $value) => ['value' => (string) $value, 'label' => (string) $text])->values()->all();
    $live = str_starts_with((string) $modelModifier, 'live');
    $invalid = $errors->has($name) || ($multiple && $errors->has($name.'.*'));
@endphp

<x-forms.field :id="$id" :name="$name" :label="$label" :required="$required" :hint="$hint">
    <div class="searchable-select" wire:key="{{ $id }}-{{ md5(json_encode($list)) }}"
         x-data="searchableSelect({ value: $wire.$entangle(@js($name), @js($live)), options: @js($list), multiple: @js((bool) $multiple) })"
         x-on:click.outside.capture="close()" x-on:keydown.escape.stop="close(true)">
        <button type="button" id="{{ $id }}" @class(['form-select', 'searchable-select-toggle', 'is-invalid' => $invalid])
                x-ref="toggle" x-on:click="toggle()" x-on:keydown.arrow-down.prevent="openList()"
                aria-haspopup="listbox" :aria-expanded="open" @if ($required) aria-required="true" @endif>
            @if ($multiple)
                <template x-for="option in selectedOptions()" :key="option.value">
                    <span class="searchable-select-chip">
                        <span x-text="option.label"></span>
                        <span role="button" tabindex="-1" class="searchable-select-chip-remove" :aria-label="'Quitar ' + option.label"
                              x-on:click.stop="remove(option.value)">&times;</span>
                    </span>
                </template>
                <span class="searchable-select-placeholder" x-show="selectedOptions().length === 0">{{ $placeholder }}</span>
            @else
                <span class="searchable-select-value" :class="{ 'searchable-select-placeholder': ! selectedLabel() }"
                      x-text="selectedLabel() || @js($placeholder)"></span>
            @endif
        </button>

        <div class="dropdown-menu searchable-select-menu" :class="{ 'show': open }">
            <div class="searchable-select-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="form-control form-control-sm" x-ref="search" x-model="query" autocomplete="off"
                       placeholder="{{ $searchPlaceholder }}" aria-label="{{ $searchPlaceholder }}" aria-controls="{{ $id }}-list"
                       x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
                       x-on:keydown.enter.prevent="choose(active)" x-on:keydown.tab="close()">
            </div>
            <div class="searchable-select-options" id="{{ $id }}-list" role="listbox" @if ($multiple) aria-multiselectable="true" @endif>
                @unless ($multiple)
                    <button type="button" class="dropdown-item searchable-select-clear" x-show="hasValue() && query === ''" x-on:click="clear()">
                        {{ $placeholder }}
                    </button>
                @endunless
                <template x-for="(option, index) in filtered()" :key="option.value">
                    <button type="button" class="dropdown-item" role="option" :aria-selected="isSelected(option.value)"
                            :class="{ 'active': index === active, 'is-selected': isSelected(option.value) }"
                            x-on:click="choose(index)" x-on:mouseenter="active = index">
                        @if ($multiple)
                            <i class="bi" :class="isSelected(option.value) ? 'bi-check-square-fill' : 'bi-square'" aria-hidden="true"></i>
                        @endif
                        <span x-text="option.label"></span>
                    </button>
                </template>
                <div class="searchable-select-empty" x-show="filtered().length === 0">Sin coincidencias</div>
            </div>
            @if ($multiple)
                <div class="searchable-select-footer">
                    <button type="button" class="btn btn-sm btn-primary" x-on:click="close(true)">Listo</button>
                </div>
            @endif
        </div>
    </div>
</x-forms.field>
