<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Reportes que arman sus filas en memoria (arreglos) y las filtran, ordenan y paginan sin volver a la base:
 * reportes de proveedores (información completa y terceros PEP, 2026-12-14).
 *
 * Qué declara el componente: HasColumnFilters (columns(), propiedades filter* y $perPage), HasSortableColumns
 * ($sortBy, $sortDirection), WithPagination y allReportRows() con todas las filas sin filtrar. Cada fila es un
 * arreglo cuyas llaves coinciden con las de columns(); la llave 'key' identifica la fila (wire:key).
 *
 * Filtros: texto = contiene, sin tildes ni mayúsculas (ej. "sinu" encuentra "Sinú"); select = igual al valor.
 * Una columna puede declarar 'search' => [otras llaves] para buscar también en ellas (ej. nombre + NIT).
 * 'filter' admite una ruta con punto hacia un arreglo de filtros (ej. 'filters.name' con public array $filters).
 */
trait FiltersArrayRows
{
    /**
     * Todas las filas del reporte, sin filtros.
     *
     * @return list<array<string, mixed>>
     */
    abstract protected function allReportRows(): array;

    /** Llave por la que se ordena a igualdad (y si la columna pedida no es ordenable). */
    protected function defaultSortKey(): string
    {
        return 'name';
    }

    /**
     * Filas con los filtros de columna y el orden aplicados: alimentan la tabla y la exportación. Los valores
     * vacíos quedan siempre al final, en cualquier dirección.
     *
     * @return list<array<string, mixed>>
     */
    protected function filteredReportRows(): array
    {
        $rows = array_values(array_filter($this->allReportRows(), fn (array $row): bool => $this->rowMatchesFilters($row)));
        $default = $this->defaultSortKey();
        $sortBy = in_array($this->sortBy, $this->sortableColumns(), true) ? $this->sortBy : $default;
        $direction = $this->sortDirection === 'desc' ? -1 : 1;

        usort($rows, function (array $a, array $b) use ($sortBy, $direction, $default): int {
            $emptyA = ($a[$sortBy] ?? null) === null || ($a[$sortBy] ?? '') === '';
            $emptyB = ($b[$sortBy] ?? null) === null || ($b[$sortBy] ?? '') === '';

            if ($emptyA !== $emptyB) {
                return $emptyA ? 1 : -1;
            }

            $compare = is_string($a[$sortBy] ?? null) && is_string($b[$sortBy] ?? null)
                ? strnatcasecmp(self::plain($a[$sortBy]), self::plain($b[$sortBy]))
                : ($a[$sortBy] ?? null) <=> ($b[$sortBy] ?? null);

            return $compare * $direction ?: strnatcasecmp((string) ($a[$default] ?? ''), (string) ($b[$default] ?? ''));
        });

        return $rows;
    }

    /**
     * Página actual de las filas filtradas. Si la página pedida ya no existe (cambió un filtro), muestra la última.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    protected function paginateReportRows(array $rows, string $path): LengthAwarePaginator
    {
        $perPage = $this->resolvedPerPage();
        $page = max(1, min($this->getPage(), (int) ceil(max(1, count($rows)) / $perPage)));

        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page,
            ['path' => $path, 'pageName' => 'page']);
    }

    /**
     * Opciones de un filtro select con los valores presentes en las filas, ordenados.
     *
     * @return array<string, string>
     */
    protected function rowOptions(string $column): array
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn (array $row): string => (string) ($row[$column] ?? ''),
            $this->allReportRows(),
        ), fn (string $value): bool => $value !== '')));
        sort($values, SORT_NATURAL | SORT_FLAG_CASE);

        return array_combine($values, $values);
    }

    /** @param  array<string, mixed>  $row */
    private function rowMatchesFilters(array $row): bool
    {
        foreach ($this->columns() as $column => $meta) {
            $value = ($meta['filter'] ?? null) ? (string) data_get($this, $meta['filter'], '') : '';

            if ($value === '') {
                continue;
            }

            if (($meta['type'] ?? 'text') === 'select') {
                if ((string) ($row[$column] ?? '') !== $value) {
                    return false;
                }

                continue;
            }

            $haystack = implode(' ', array_map(fn (string $key): string => (string) ($row[$key] ?? ''), [$column, ...($meta['search'] ?? [])]));

            if (! str_contains(self::plain($haystack), self::plain($value))) {
                return false;
            }
        }

        return true;
    }

    /** Texto sin tildes y en minúscula para comparar. */
    private static function plain(string $value): string
    {
        return str($value)->ascii()->lower()->value();
    }
}
