<?php

namespace App\Livewire\Concerns;

/**
 * Configuración de columnas visibles de un listado (botón de columnas en <x-data-table>).
 *
 * Las columnas salen de columns(); una columna con 'hideable' => false no se puede ocultar.
 * La preferencia se guarda por usuario: el componente declara la propiedad con su
 * propia clave de sesión (un trait no declara propiedades que varían por consumidor):
 *
 *     #[Session(key: 'modulo.index.hiddenColumns-{authId}')]
 *     public array $hiddenColumns = [];
 *
 * Ocultar es solo visual (CSS en <x-data-table>): no cambia la consulta ni la exportación.
 *
 * Qué declara el componente además de $hiddenColumns: columns(), HasAuthScopedSession (para la
 * clave {authId}) y WithPagination (toggleColumn() reinicia la página al limpiar un filtro).
 * La vista pasa :columns y :hidden-columns="$this->activeHiddenColumns()" a <x-data-table>.
 */
trait HasColumnVisibility
{
    /** Mismas columnas del listado (las comparte con HasColumnFilters). */
    abstract protected function columns(): array;

    /**
     * Muestra u oculta una columna; siempre queda al menos una visible.
     * Se ignoran las columnas inexistentes o con 'hideable' => false.
     * Ej. 3 columnas con 2 ya ocultas: ocultar la tercera no hace nada (3 − 2 = 1 visible).
     */
    public function toggleColumn(string $column): void
    {
        $columns = $this->columns();

        if (! array_key_exists($column, $columns) || ($columns[$column]['hideable'] ?? true) === false) {
            return;
        }

        $hidden = $this->activeHiddenColumns();

        if (in_array($column, $hidden, true)) {
            $this->hiddenColumns = array_values(array_diff($hidden, [$column]));

            return;
        }

        if (count($columns) - count($hidden) <= 1) {
            return;
        }

        $this->hiddenColumns = [...$hidden, $column];

        // Un filtro activo en una columna oculta filtraría sin que el usuario lo vea: se limpia.
        $filter = $columns[$column]['filter'] ?? null;

        // El filtro puede ser una propiedad (filterName) o una ruta dentro de un arreglo (filters.name, reportes en memoria).
        if ($filter !== null && (string) data_get($this, $filter, '') !== '') {
            str_contains($filter, '.') ? data_set($this, $filter, '') : $this->reset($filter);
            $this->resetPage();

            if (method_exists($this, 'clearSelection')) {
                $this->clearSelection();
            }
        }
    }

    /** Botón "Mostrar todas": vuelve a la vista por defecto (ninguna oculta). */
    public function showAllColumns(): void
    {
        $this->hiddenColumns = [];
    }

    /**
     * Columnas ocultas que todavía existen en columns() (la sesión puede traer claves antiguas).
     *
     * @return list<string>
     */
    public function activeHiddenColumns(): array
    {
        return array_values(array_intersect($this->hiddenColumns, array_keys($this->columns())));
    }
}
