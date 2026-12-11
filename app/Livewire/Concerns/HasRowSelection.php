<?php

namespace App\Livewire\Concerns;

use App\Support\BulkSelection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * Selección de filas por checkbox en tablas con WithPagination.
 *
 * Mantiene un arreglo de IDs seleccionados ($selected) y la lógica de
 * "seleccionar todos" acotada a la página actual. Cuando la página completa
 * está marcada, el usuario puede ampliar la selección a todos los registros
 * que coinciden con los filtros ($selectAllMatching, patrón tipo Gmail): los
 * IDs los resuelve el servidor con la consulta filtrada del listado, nunca el
 * navegador. Pensado para usarse junto al componente <x-table.selection-banner>.
 *
 * El componente debe tener baseQuery() (la misma consulta de la tabla) o
 * sobrescribir selectionQuery().
 *
 * Qué declara el componente que lo usa:
 * - WithPagination (para que la "página actual" tenga sentido) y, si quiere el aviso de
 *   "demasiados registros", el trait Notifies.
 * - baseQuery(): Builder con los filtros activos (lo pide también ExportsRows) o selectionQuery().
 * - Normalmente se usa a través de HasBulkRowActions, que ya lo incluye.
 *
 * Flujo típico en la vista:
 * 1. <x-table.head> llama toggleSelectAll($pageIds) con los IDs de la página visible.
 * 2. Con la página completa marcada, <x-table.selection-banner> muestra matchingSelectionCount()
 *    y ofrece selectAllMatchingRows() ("Seleccionar los N registros").
 * 3. Las acciones masivas leen selectedIds() y confirman con selectedCount().
 *
 * Ejemplo: filtros que traen 2.340 registros con 25 por página. Marcar la página selecciona 25;
 * ampliar se rechaza porque 2.340 > BulkSelection::MAX_MATCHING (1.000). Si traen 640, la
 * selección ampliada actúa sobre los 640.
 */
trait HasRowSelection
{
    /**
     * IDs (como strings, por cómo llegan los checkboxes HTML) de las filas marcadas.
     *
     * @var list<string>
     */
    public array $selected = [];

    /** La selección abarca todos los registros que coinciden con los filtros; solo la activa el servidor. */
    #[Locked]
    public bool $selectAllMatching = false;

    /**
     * Alterna la selección de TODAS las filas de la página actual:
     * si ya están todas marcadas, las desmarca; si no, las marca todas.
     * Las filas marcadas en otras páginas se conservan, y siempre se cancela
     * la selección ampliada.
     *
     * Ejemplo: $selected = ['3'] y la página trae [1, 2]: queda ['3', '1', '2'].
     * Volver a llamarlo con [1, 2] deja ['3'].
     *
     * @param  array<int, int|string>  $pageIds  IDs de los registros visibles en la página actual.
     */
    public function toggleSelectAll(array $pageIds): void
    {
        $pageIds = array_map('strval', $pageIds);

        $allSelected = empty(array_diff($pageIds, $this->selected));

        $this->selectAllMatching = false;
        $this->selected = $allSelected
            ? array_values(array_diff($this->selected, $pageIds))
            : array_values(array_unique([...$this->selected, ...$pageIds]));
    }

    /**
     * Amplía la selección a todos los registros que coinciden con los filtros.
     * Si superan BulkSelection::MAX_MATCHING (1.000) no amplía nada y avisa: así una
     * acción masiva nunca recorre miles de registros en una sola petición.
     * Solo marca la bandera; los IDs se resuelven después en selectedIds().
     */
    public function selectAllMatchingRows(): void
    {
        $count = $this->selectionQuery()->count();

        if ($count > BulkSelection::MAX_MATCHING) {
            // El aviso solo se muestra si el componente usa Notifies (no todos los listados lo usan).
            if (in_array(Notifies::class, class_uses_recursive($this), true)) {
                $this->toastError('Los filtros traen '.number_format($count).' registros: el máximo por acción es '
                    .number_format(BulkSelection::MAX_MATCHING).'. Afine los filtros.');
            }

            return;
        }

        $this->selectAllMatching = true;
    }

    /** Desmarca todo, incluida la selección ampliada (la usan también las acciones masivas al terminar). */
    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAllMatching = false;
    }

    /**
     * Hook de trait de Livewire: marcar o desmarcar una fila, o cambiar un filtro,
     * cancela la selección ampliada (para no procesar registros distintos a los contados).
     *
     * Livewire lo llama después de updated() del componente y antes de updated{Propiedad}();
     * recibe la ruta completa de la propiedad (ej. 'selected.3', 'filterName').
     * - Cambia 'selected': solo se apaga la bandera; las casillas marcadas se conservan.
     * - Cambia un filtro, 'search', 'perPage' u 'onlyWithStock': se limpia toda la selección.
     * Sin selección ampliada no hace nada (HasColumnFilters limpia la selección por su cuenta).
     */
    public function updatedHasRowSelection(string $property): void
    {
        if (! $this->selectAllMatching) {
            return;
        }

        $root = explode('.', $property)[0];

        if ($root === 'selected') {
            $this->selectAllMatching = false;
        } elseif (str_starts_with($root, 'filter') || in_array($root, ['search', 'perPage', 'onlyWithStock'], true)) {
            $this->clearSelection();
        }
    }

    /**
     * Cantidad real de registros sobre los que actuarán las acciones masivas (para el texto
     * de las confirmaciones). Con selección ampliada = mín(total filtrado, 1.000); si no,
     * la cantidad de casillas marcadas.
     */
    public function selectedCount(): int
    {
        return $this->selectAllMatching
            ? min($this->selectionQuery()->count(), BulkSelection::MAX_MATCHING)
            : count($this->selected);
    }

    /**
     * Total de registros que coinciden con los filtros, solo cuando el aviso de selección
     * debe mostrarse (página completa marcada o selección ampliada); null en otro caso.
     *
     * @param  array<int, int|string>  $pageIds
     */
    public function matchingSelectionCount(array $pageIds): ?int
    {
        $pageIds = array_map('strval', $pageIds);
        $pageSelected = $pageIds !== [] && empty(array_diff($pageIds, $this->selected));

        return ($this->selectAllMatching || $pageSelected) ? $this->selectionQuery()->count() : null;
    }

    /**
     * Abre el modal de edición del único registro seleccionado y limpia la selección.
     *
     * Así, al guardar o cancelar no queda la fila marcada y el usuario puede marcar
     * otra y volver a editar sin desmarcar la anterior. El modal sigue autorizando
     * el registro recibido; aquí solo se acepta un evento "open-*-edit".
     *
     * Recibe el nombre del evento y el nombre del parámetro que espera el #[On] del modal
     * (ej. editSelected('open-user-edit', 'userId') despacha open-user-edit con userId: 7).
     * No hace nada con selección ampliada, con 0 o más de una fila marcada, o si el evento
     * o el parámetro no tienen la forma permitida (ambos llegan del navegador).
     */
    public function editSelected(string $event, string $param): void
    {
        if ($this->selectAllMatching || count($this->selected) !== 1
            || preg_match('/^open-[a-z-]+-edit$/', $event) !== 1 || preg_match('/^[a-zA-Z]+$/', $param) !== 1) {
            return;
        }

        $id = $this->selectedIds()[0];
        $this->clearSelection();
        $this->dispatch($event, ...[$param => $id]);
    }

    /**
     * Consulta de la que salen los registros de "seleccionar todos los que coinciden":
     * por defecto la misma del listado (filtros activos incluidos).
     *
     * @return Builder<covariant Model>
     */
    protected function selectionQuery(): Builder
    {
        return $this->baseQuery();
    }

    /**
     * Los IDs seleccionados como enteros, útiles para queries (whereIn, etc.).
     * Con la selección ampliada se obtienen de la consulta filtrada (hasta el máximo).
     * Se quita el orden (reorder) porque no importa para actuar y abarata la consulta;
     * la llave se pide calificada (tabla.id) por si la consulta tiene joins.
     *
     * @return list<int>
     */
    protected function selectedIds(): array
    {
        if ($this->selectAllMatching) {
            $query = $this->selectionQuery();

            return array_values($query->toBase()->reorder()->limit(BulkSelection::MAX_MATCHING)
                ->pluck($query->getModel()->getQualifiedKeyName())
                ->map(fn (mixed $id): int => (int) $id)->all());
        }

        return array_map('intval', $this->selected);
    }
}
