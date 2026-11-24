{{--
    Fila de filtros por columna, generada desde columns().

    Los filtros de texto son type="search" con autocomplete="off": el autocompletado del navegador
    (Edge) llenaba el filtro "Nombre" con los datos del usuario al autocompletar un formulario en un
    modal. Eso refrescaba el listado detrás del modal y dejaba el filtro guardado en la sesión.
--}}
@props(['columns', 'withSelection' => true])

@if ($withSelection)<th></th>@endif
@foreach ($columns as $meta)
    <th>
        @if (($meta['filter'] ?? null) === null)
        @elseif (($meta['type'] ?? 'text') === 'select')
            <x-forms.select wire:model.live="{{ $meta['filter'] }}" :options="$meta['options']" placeholder="Todos" />
        @else
            <input type="search" wire:model.live.debounce.300ms="{{ $meta['filter'] }}" class="form-control form-control-sm"
                   autocomplete="off" aria-label="Filtrar {{ $meta['label'] }}">
        @endif
    </th>
@endforeach
