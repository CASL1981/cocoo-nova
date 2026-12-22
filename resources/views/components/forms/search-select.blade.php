{{--
    Campo de búsqueda con lista de resultados (alternativa a Select2 sin jQuery).

    El texto se enlaza a una propiedad Livewire ($search) con debounce; el componente
    que lo usa calcula los resultados en el servidor y recibe la opción elegida en el
    método $select. Así no hay DOM manipulado por terceros que choque con Livewire.

    Teclado (2026-12-22, igual que searchable-select): ↓/↑ recorren los resultados, Enter elige el marcado (o el
    primero si no hay ninguno marcado) y Esc cierra. Al escribir se reinicia la marca porque los resultados cambian.

    La lista se cierra al elegir, con Esc, con Tab o con un clic afuera. El clic afuera se escucha en
    fase de captura (.capture): x-modal detiene la propagación de los clics en .modal-content y sin
    captura nunca llegaría a document (la lista quedaba abierta tapando los demás campos).
--}}
@props([
    'name',                   // Clave del error de validación (ej. form.product_id).
    'search',                 // Propiedad Livewire con el texto de búsqueda.
    'select',                 // Método Livewire que recibe el valor elegido.
    'results' => [],          // [valor => etiqueta]
    'label' => null,
    'placeholder' => 'Buscar...',
    'id' => null,
    'required' => false,      // Asterisco en la etiqueta (la validación es del servidor).
    'hint' => null,
])

@php $id = $id ?? str_replace('.', '-', $name); @endphp

<x-forms.field :id="$id" :name="$name" :label="$label" :required="$required" :hint="$hint"
               x-data="{
                   open: false,
                   active: -1,
                   items() { return [...$el.querySelectorAll('.search-select-option')] },
                   mark(index) {
                       const items = this.items()
                       items.forEach((item, i) => item.classList.toggle('active', i === index))
                       this.active = index
                       items[index]?.scrollIntoView({ block: 'nearest' })
                   },
                   move(step) {
                       const items = this.items()
                       if (! items.length) return
                       this.open = true
                       this.mark(this.active < 0 ? (step > 0 ? 0 : items.length - 1) : (this.active + step + items.length) % items.length)
                   },
                   choose() {
                       const items = this.items()
                       const item = items[this.active >= 0 ? this.active : 0]
                       if (this.open && item) { item.click() }
                   },
               }"
               x-on:click.outside.capture="open = false" class="position-relative">
    <input id="{{ $id }}" type="text" autocomplete="off" placeholder="{{ $placeholder }}"
           wire:model.live.debounce.300ms="{{ $search }}"
           x-on:focus="open = true; $event.target.select()" x-on:click="open = true" x-on:input="open = true; active = -1"
           x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)"
           x-on:keydown.enter="if (open && items().length) { $event.preventDefault(); choose() }"
           x-on:keydown.escape="if (open) { open = false; $event.stopPropagation() }" x-on:keydown.tab="open = false"
           @if ($required) aria-required="true" @endif
           {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>

    @if (count($results) > 0)
        <div class="dropdown-menu w-100 shadow-sm overflow-auto" style="max-height: 16rem;" :class="{ 'show': open }">
            @foreach ($results as $value => $text)
                <button type="button" class="dropdown-item text-wrap search-select-option" tabindex="-1" wire:key="{{ $id }}-option-{{ $value }}"
                        wire:click="{{ $select }}(@js((string) $value))" x-on:click="open = false; active = -1">{{ $text }}</button>
            @endforeach
        </div>
    @endif

</x-forms.field>
