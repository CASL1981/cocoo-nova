<?php

namespace App\Livewire\Concerns;

use App\Actions\Imports\ImportRows;
use App\Contracts\RowImporter;
use App\Exports\ImportTemplateExport;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Importación masiva desde Excel/CSV para un listado (modal <x-table.import>).
 *
 * El componente define qué se importa con importer() y cómo refrescar el
 * listado con afterImport(). Requiere el permiso {modulo}-import (habilidad
 * "import" de la Policy). Requiere además el trait Notifies.
 *
 * Qué declara el componente: importer() (un RowImporter por modelo), afterImport() (normalmente
 * unset del #[Computed] del paginador) y Notifies. Opcional: authorizeImport() cuando el permiso
 * depende de otro registro. En la vista: <x-table.import> o la prop importable de <x-table.actions>.
 *
 * Flujo: openImport() → el usuario elige archivo → import() valida, ejecuta ImportRows
 * (todo o nada) → si falla, muestra los errores "Fila N" en el modal; si no, cierra,
 * llama afterImport() y avisa cuántos se crearon y actualizaron.
 */
trait ImportsRows
{
    use WithFileUploads;

    /** Visibilidad del modal de importación. */
    public bool $showImport = false;

    /** Archivo cargado temporalmente por Livewire. */
    public ?TemporaryUploadedFile $importFile = null;

    /** @var list<string> Errores por fila de la última importación fallida. */
    public array $importErrors = [];

    /** Importador del modelo: columnas de la plantilla, clave de upsert, reglas y guardado. */
    abstract protected function importer(): RowImporter;

    /** Refresca los datos del listado tras una importación exitosa. */
    abstract protected function afterImport(): void;

    /** Abre el modal limpio (sin archivo ni errores previos); 403 sin la habilidad 'import'. */
    public function openImport(): void
    {
        $this->authorizeImport();

        $this->resetImportState();
        $this->showImport = true;
    }

    public function closeImport(): void
    {
        $this->showImport = false;
        $this->resetImportState();
    }

    /**
     * Importa el archivo cargado. Archivo obligatorio, .xlsx o .csv ('txt' porque así se
     * detecta a veces un CSV) y máximo 10.240 KB = 10 MB. La importación es todo o nada:
     * con un solo error de fila no se guarda ninguna y los errores quedan en $importErrors.
     * Vuelve a autorizar porque el método se puede llamar sin abrir el modal.
     */
    public function import(): void
    {
        $this->authorizeImport();
        $importer = $this->importer();

        $this->importErrors = [];
        $this->validate(
            ['importFile' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240']],
            [
                'importFile.required' => 'Seleccione un archivo.',
                'importFile.mimes' => 'El archivo debe ser Excel (.xlsx) o CSV.',
                'importFile.max' => 'El archivo no debe superar 10 MB.',
            ],
        );

        /** @var TemporaryUploadedFile $file */
        $file = $this->importFile;
        $result = app(ImportRows::class)->execute($importer, $file);

        if ($result->failed()) {
            $this->importErrors = $result->errors;
            $this->toastError('No se importó ningún registro: corrija los errores del archivo.');

            return;
        }

        $this->closeImport();
        $this->afterImport();
        $this->toastSuccess("Importación completada: {$result->created} creado(s), {$result->updated} actualizado(s).");
    }

    /**
     * Descarga la plantilla vacía con los encabezados de columns() del importador.
     * Nombre: plantilla-{modelo en kebab-case}.xlsx (ej. plantilla-economic-activity.xlsx).
     */
    public function downloadImportTemplate(): BinaryFileResponse
    {
        $this->authorizeImport();
        $importer = $this->importer();

        $name = Str::kebab(class_basename($importer->modelClass()));

        return Excel::download(new ImportTemplateExport(array_keys($importer->columns())), "plantilla-{$name}.xlsx");
    }

    /**
     * Habilidad "import" de la Policy del modelo importado. Se sobrescribe cuando la
     * importación depende de otro registro (ej. ítems del pendiente abierto).
     */
    protected function authorizeImport(): void
    {
        Gate::authorize('import', $this->importer()->modelClass());
    }

    /** Quita el archivo, los errores de filas y el error de validación del campo. */
    private function resetImportState(): void
    {
        $this->reset('importFile', 'importErrors');
        $this->resetValidation('importFile');
    }
}
