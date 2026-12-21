<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Filtros por columna derivados de columns(): aplica, limpia y reinicia
 * la paginación sin listar cada propiedad de filtro a mano.
 *
 * Requiere que columns() devuelva: campo => ['label', 'filter', 'type'?, 'options'?, 'query'?].
 * 'query' nombra un método del componente (Builder $query, string $value) para columnas calculadas.
 *
 * Qué declara el componente que lo usa:
 * - columns(), WithPagination y una propiedad pública string por cada 'filter' (vacío = sin filtro),
 *   normalmente con #[Session(key: 'modulo.index.filterX-{authId}')] + HasAuthScopedSession.
 * - public int $perPage (tamaño de página elegido) y, para ordenar, HasSortableColumns con
 *   $sortBy y $sortDirection (este trait le entrega sortableColumns()).
 * - Opcional: perPageOptions() si el listado ofrece otros tamaños.
 *
 * Uso: paginador = applySort(applyColumnFilters($query))->paginate(resolvedPerPage()).
 */
trait HasColumnFilters
{
    /** @return array<string, array<string, mixed>> */
    abstract protected function columns(): array;

    /**
     * Hook de trait de Livewire (updated + nombre del trait): al cambiar un filtro
     * o el tamaño de página, vuelve a la primera página y limpia la selección.
     * Un filtro se reconoce porque su propiedad empieza por "filter" (convención obligatoria).
     * Livewire lo llama después de updated() del componente y antes de updated{Propiedad}().
     */
    public function updatedHasColumnFilters(string $property): void
    {
        if ($property === 'perPage' || str_starts_with($property, 'filter')) {
            $this->resetPage();
            $this->clearSelectionIfSelectable();
        }
    }

    /** Botón "Limpiar": devuelve todos los filtros declarados en columns() a su valor inicial. */
    public function resetFilters(): void
    {
        $filters = array_values(array_filter(array_column($this->columns(), 'filter')));

        // reset([]) de Livewire reinicia TODAS las propiedades (también ids #[Locked] como el contrato de las
        // novedades): un listado sin filtros solo vuelve a la primera página.
        if ($filters !== []) {
            $this->reset($filters);
        }

        $this->resetPage();
        $this->clearSelectionIfSelectable();
    }

    /**
     * Tamaños de página permitidos; el componente puede sobrescribirlo.
     *
     * @return list<int>
     */
    public function perPageOptions(): array
    {
        return [10, 25, 50, 100];
    }

    /**
     * Tamaño de página validado contra las opciones permitidas: $perPage llega del navegador
     * (o de una sesión vieja), así que un valor fuera de la lista (ej. 5000) vuelve a 10.
     */
    protected function resolvedPerPage(): int
    {
        return in_array($this->perPage, $this->perPageOptions(), true) ? $this->perPage : 10;
    }

    /**
     * Las columnas ordenables son las mismas definidas en columns().
     * Por eso toda clave de columns() debe ser una columna real de la tabla (o el componente
     * sobrescribe este método): ordenar por una inexistente da un error 500.
     *
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return array_keys($this->columns());
    }

    /**
     * Texto: coincidencia parcial. Select: coincidencia exacta.
     * Ej. filterName = 'pap' → WHERE name LIKE '%pap%'; filterStatus = 'inactive' → WHERE status = 'inactive'.
     * Los filtros vacíos ('') se omiten; 'query' delega en el método del componente.
     */
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applyColumnFilters(Builder $query): Builder
    {
        foreach ($this->columns() as $column => $meta) {
            $value = ($meta['filter'] ?? null) ? $this->{$meta['filter']} : '';

            if ($value === '') {
                continue;
            }

            // Columnas calculadas (sin campo en BD): el componente aplica el filtro en su método.
            if (isset($meta['query'])) {
                $this->{$meta['query']}($query, $value);

                continue;
            }

            ($meta['type'] ?? 'text') === 'select'
                ? $query->where($column, $value)
                // % y _ escritos por el usuario se buscan como texto, no como comodines (2026-12-10).
                : $query->where($column, 'like', '%'.addcslashes((string) $value, '%_\\').'%');
        }

        return $query;
    }

    /** Limpia la selección de filas cuando el listado también usa HasRowSelection. */
    private function clearSelectionIfSelectable(): void
    {
        if (method_exists($this, 'clearSelection')) {
            $this->clearSelection();
        }
    }
}
