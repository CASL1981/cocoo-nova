<?php

// app/Livewire/Concerns/HasBulkRowActions.php

namespace App\Livewire\Concerns;

use App\Contracts\HasToggleableStatus;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Acciones masivas estándar de los listados (botones de <x-table.actions>): eliminar,
 * activar/inactivar y restaurar las filas marcadas, más el color de fila por estado.
 *
 * Qué declara el componente que lo usa:
 * - rowModelClass(): clase del modelo de las filas (ej. Characteristic::class).
 * - computedRowsProperty(): nombre de la propiedad #[Computed] con el paginador, para
 *   refrescarla al terminar (ej. 'characteristics').
 * - baseQuery() (lo pide HasRowSelection, incluido aquí) y el trait Notifies (toasts).
 * - Opcional: restoreDeniedMessage() con el motivo propio de las restauraciones negadas.
 *
 * Cada fila se autoriza por separado con su Policy (delete, toggle, restore): las no
 * autorizadas se omiten y se cuentan, sin detener las demás. Al terminar se limpia la
 * selección, se refresca el paginador y se muestran los toasts.
 */
trait HasBulkRowActions
{
    use HasRowSelection;

    // Ya NO se declara: protected string $computedRowsProperty = 'items';
    // Cada componente lo expone mediante este método — igual que
    // sortableColumns() en HasSortableColumns. Declarar una propiedad con
    // valor por defecto DENTRO de un trait rompe en cuanto el componente
    // que lo usa necesita un valor distinto (ver el error de $sortBy que
    // ya tuvimos): PHP exige que la declaración sea idéntica en ambos
    // lados, así que propiedades con estado específico de cada pantalla
    // nunca deben vivir en el trait.
    abstract protected function computedRowsProperty(): string;

    /**
     * Elimina (soft delete) las filas marcadas que la Policy deje eliminar ('delete').
     * Las ya eliminadas no se vuelven a procesar: la consulta las excluye por SoftDeletes.
     */
    public function deleteSelected(): void
    {
        $this->runBulkAction('delete', fn ($row) => $row->delete(), 'eliminado(s)');
    }

    /**
     * Activa las inactivas e inactiva las activas (habilidad 'toggle'). Solo cambia filas
     * cuyo modelo implementa HasToggleableStatus; en las demás no hace nada, pero igual
     * cuentan como "actualizadas" en el mensaje.
     */
    public function toggleSelected(): void
    {
        $this->runBulkAction('toggle', function ($row) {
            if ($row instanceof HasToggleableStatus) {
                $row->toggleStatus();
            }
        }, 'actualizado(s)');
    }

    /**
     * Restaura las filas eliminadas marcadas (habilidad 'restore' = permiso reverse más las
     * reglas de cada Policy, ej. padre no eliminado). Solo busca entre las eliminadas, así que
     * las filas vigentes marcadas se ignoran sin contarse.
     */
    public function restoreSelected(): void
    {
        $model = $this->rowModelClass();

        $count = $denied = 0;
        foreach ($model::onlyTrashed()->whereKey($this->selectedIds())->get() as $row) {
            if (Gate::allows('restore', $row)) {
                $row->restore();
                $count++;
            } else {
                $denied++;
            }
        }

        $this->finishBulkAction($count, 'restaurado(s)', $denied, $this->restoreDeniedMessage());
    }

    /**
     * Hay exactamente una fila marcada y no está eliminada: habilita Editar y Duplicar en
     * <x-table.actions> (prop single-active). Mira solo las casillas, no la selección ampliada.
     */
    public function singleActiveSelected(): bool
    {
        if (count($this->selected) !== 1) {
            return false;
        }

        $model = $this->rowModelClass();

        return $model::whereKey($this->selectedIds())->whereNull('deleted_at')->exists();
    }

    /**
     * Clase de la fila: roja si está eliminada, amarilla si está inactiva.
     * "Inactiva" = su columna status es un enum cuyo valor es 'inactive' (Status y similares);
     * los enums con otros valores (ej. estados de documentos) no se colorean.
     */
    public function rowStatusClass(mixed $row): string
    {
        if (! $row instanceof Model) {
            return '';
        }

        if (method_exists($row, 'trashed') && $row->trashed()) {
            return 'table-danger';
        }

        if (isset($row->status) && $row->status instanceof \BackedEnum) {
            return $row->status->value === 'inactive' ? 'table-warning' : '';
        }

        return '';
    }

    /** Clase del modelo de las filas del listado (ej. Characteristic::class). */
    abstract protected function rowModelClass(): string;

    /**
     * Ejecuta la acción sobre cada fila seleccionada que la Policy autorice.
     * Las filas no autorizadas se omiten y se informan al usuario con $deniedMessage
     * (o un mensaje genérico), en lugar de fallar en silencio.
     */
    private function runBulkAction(string $ability, Closure $action, string $verb, ?string $deniedMessage = null): void
    {
        $model = $this->rowModelClass();

        $count = $denied = 0;
        foreach ($model::whereKey($this->selectedIds())->get() as $row) {
            if (Gate::allows($ability, $row)) {
                $action($row);
                $count++;
            } else {
                $denied++;
            }
        }

        $this->finishBulkAction($count, $verb, $denied, $deniedMessage);
    }

    /**
     * Motivo que se muestra cuando la Policy no deja restaurar alguna fila (ej. un período que se cruza con
     * otro). Los componentes lo sobrescriben; null usa el mensaje genérico.
     */
    protected function restoreDeniedMessage(): ?string
    {
        return null;
    }

    /**
     * Cierra una acción masiva: limpia la selección, refresca el paginador y avisa.
     * Mensajes: éxito si se procesó al menos una fila o no hubo omitidas (por eso, sin filas
     * procesables, muestra "0 registro(s) ..."); error aparte con la cantidad omitida.
     * Ejemplo: 5 marcadas, 3 autorizadas → "3 registro(s) eliminado(s)" y "2 registro(s) omitido(s): ...".
     */
    private function finishBulkAction(int $count, string $verb, int $denied = 0, ?string $deniedMessage = null): void
    {
        $this->clearSelection();
        // Olvida el #[Computed] del paginador para que la tabla se vuelva a consultar.
        unset($this->{$this->computedRowsProperty()});

        if ($count > 0 || $denied === 0) {
            $this->toastSuccess("{$count} registro(s) {$verb}");
        }

        if ($denied > 0) {
            $this->toastError("{$denied} registro(s) omitido(s): ".($deniedMessage ?? 'no tienes permiso o su estado no permite esta acción.'));
        }
    }
}
