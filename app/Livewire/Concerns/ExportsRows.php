<?php

namespace App\Livewire\Concerns;

use App\Exports\GenericExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exporta a Excel/CSV la consulta del listado con filtros y orden activos.
 *
 * Qué declara el componente: los métodos abstractos de abajo y HasSortableColumns (export()
 * usa applySort()). baseQuery() es la MISMA consulta que alimenta la tabla, así lo exportado
 * coincide con lo filtrado; no se pagina ni respeta las columnas ocultas (se exporta todo).
 * En exportRow() se comprueba el tipo con instanceof (no con @param), ver CharacteristicList.
 */
trait ExportsRows
{
    /** Modelo cuya Policy autoriza la exportación con 'viewAny' (= permiso read). */
    abstract protected function rowModelClass(): string;

    /** @return Builder<covariant Model> */
    abstract protected function baseQuery(): Builder;

    /** Nombre base del archivo, sin fecha ni extensión (ej. 'caracteristicas'). */
    abstract protected function exportFileName(): string;

    /** @return list<string> Encabezados de las columnas, en el mismo orden de exportRow(). */
    abstract protected function exportHeadings(): array;

    /** @return list<mixed> Valores de una fila del archivo. */
    abstract protected function exportRow(Model $row): array;

    /**
     * Descarga el listado en 'xlsx' o 'csv' (cualquier otro formato responde 404).
     * Nombre del archivo: {exportFileName}-{Y-m-d_His}.{formato},
     * ej. caracteristicas-2026-12-10_153045.xlsx.
     */
    public function export(string $format): BinaryFileResponse
    {
        Gate::authorize('viewAny', $this->rowModelClass());

        // El formato llega desde el cliente: solo se aceptan los soportados.
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        $export = new GenericExport(
            query: $this->applySort($this->baseQuery()),
            headings: $this->exportHeadings(),
            mapRow: fn (Model $row) => $this->exportRow($row),
        );

        return Excel::download($export, $this->exportFileName().'-'.now()->format('Y-m-d_His').'.'.$format);
    }
}
