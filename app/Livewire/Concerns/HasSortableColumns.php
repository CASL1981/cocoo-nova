<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Comportamiento de ordenamiento de tablas (alternar columna/dirección
 * y aplicar el orden al query).
 *
 * IMPORTANTE: este trait NO declara $sortBy ni $sortDirection.
 * Cada componente que lo use debe declarar esas dos propiedades él mismo
 * (normalmente con su propio #[Session(key: '...')], ya que la clave y el
 * valor por defecto varían según la pantalla — por ejemplo, Role y User
 * ordenan por 'id' mientras que ServicePoint ordena por 'code').
 * Declarar las propiedades aquí causaba un conflicto fatal de PHP en
 * cuanto una pantalla nueva usara un valor por defecto distinto al de
 * otra, porque PHP exige que una clase y un trait que comparten el
 * nombre de una propiedad tengan una declaración idéntica.
 */
trait HasSortableColumns
{
    /**
     * Clic en el encabezado de una columna: primer clic ordena ascendente, el siguiente
     * descendente y luego vuelve a ascendente. Cambiar de columna siempre empieza en
     * ascendente. Vuelve a la página 1 (requiere WithPagination). Ignora columnas que no
     * estén en sortableColumns() (el nombre llega del navegador).
     */
    public function sort(string $column): void
    {
        if (! in_array($column, $this->sortableColumns(), true)) {
            return;
        }

        $this->sortDirection = ($this->sortBy === $column && $this->sortDirection === 'asc') ? 'desc' : 'asc';
        $this->sortBy = $column;
        $this->resetPage();
    }

    /**
     * Agrega el ORDER BY al query. Si $sortBy no es ordenable (ej. una sesión vieja con una
     * columna que ya no existe) usa la primera ordenable, o 'id' si no hay; cualquier
     * dirección distinta de 'desc' se toma como 'asc'.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applySort(Builder $query): Builder
    {
        $columns = $this->sortableColumns();
        $column = in_array($this->sortBy, $columns, true) ? $this->sortBy : ($columns[0] ?? 'id');
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        $expressions = $this->sortExpressions()[$column] ?? $column;

        foreach (is_array($expressions) ? $expressions : [$expressions] as $expression) {
            $query->orderBy($expression, $direction);
        }

        return $query;
    }

    /**
     * Orden especial de columnas cuyo valor visible no es el de la columna (2026-12-10). Por defecto ninguno:
     * cada columna ordena por sí misma. Un componente lo sobrescribe con columna => expresión (o lista de
     * expresiones) para orderBy, ej. ordenar "Rol" por el nombre del rol en vez de por role_id:
     * ['role_id' => Role::query()->select('name')->whereColumn('roles.id', 'users.role_id')].
     *
     * @return array<string, mixed>
     */
    protected function sortExpressions(): array
    {
        return [];
    }

    /**
     * Cada componente define cuáles de sus columnas son ordenables.
     *
     * @return list<string>
     */
    abstract protected function sortableColumns(): array;
}
