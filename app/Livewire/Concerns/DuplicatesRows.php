<?php

namespace App\Livewire\Concerns;

use App\Actions\DuplicateRecord;
use App\Contracts\Duplicable;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Botón "Duplicar" de los listados: copia directa del registro con DuplicateRecord.
 *
 * Autoriza con la habilidad "duplicate" de la Policy (mismo permiso de crear
 * más las reglas propias del modelo). Requiere Notifies y, para duplicateSelected(),
 * HasRowSelection; el modelo debe implementar App\Contracts\Duplicable.
 *
 * Qué declara el componente: rowModelClass() y computedRowsProperty() (los mismos de
 * HasBulkRowActions), Notifies, y una Policy con la habilidad duplicate(). En la vista,
 * <x-table.actions duplicable> muestra el botón que llama duplicateSelected().
 * La copia la arma el modelo en prepareDuplicate() (únicos con sufijo -COPIA, estado Inactivo).
 */
trait DuplicatesRows
{
    /** Clase del modelo que se duplica. */
    abstract protected function rowModelClass(): string;

    /** Propiedad #[Computed] del paginador que se refresca tras duplicar. */
    abstract protected function computedRowsProperty(): string;

    /**
     * Duplica el único registro seleccionado y deja seleccionada la copia, lista para editar.
     * No hace nada con selección ampliada o si no hay exactamente una fila marcada.
     */
    public function duplicateSelected(): void
    {
        if ($this->selectAllMatching || count($this->selected) !== 1) {
            return;
        }

        $copy = $this->duplicateRecord($this->selectedIds()[0]);

        if ($copy) {
            $this->selected = [(string) $copy->getKey()];
        }
    }

    /**
     * Crea la copia del registro (los eliminados no se duplican), refresca la
     * tabla y notifica el número del registro nuevo.
     *
     * Devuelve la copia, o null si el origen no existe o está eliminado (toast de error) o si
     * la base de datos rechazó la copia (se registra en el log). Responde 403 si la Policy
     * niega 'duplicate'. Es protected: un componente que quiera el botón por fila lo envuelve
     * en un método público propio.
     * Ej. copiar el N° 12 crea el N° 45: "Registro N° 45 creado como copia del N° 12.",
     * más el aviso de que quedó inactivo si el modelo tiene estado.
     */
    protected function duplicateRecord(int $id): ?Model
    {
        $model = $this->rowModelClass();
        $source = $model::query()->find($id);

        if (! $source instanceof Model) {
            $this->toastError('Los registros eliminados no se pueden duplicar.');

            return null;
        }

        Gate::authorize('duplicate', $source);

        if (! $source instanceof Duplicable) {
            throw new LogicException("{$model} no implementa Duplicable.");
        }

        /** @var User $actor */
        $actor = Auth::user();

        try {
            $copy = app(DuplicateRecord::class)->execute($source, $actor);
        } catch (QueryException $e) {
            Log::error('records.duplicate_failed', ['model' => $model, 'id' => $id, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo duplicar el registro. Inténtalo de nuevo.');

            return null;
        }

        unset($this->{$this->computedRowsProperty()});

        $inactive = $copy->getAttribute('status') instanceof BackedEnum && $copy->getAttribute('status')->value === 'inactive';
        $this->toastSuccess("Registro N° {$copy->getKey()} creado como copia del N° {$id}."
            .($inactive ? ' Quedó inactivo: revise sus datos y actívelo.' : ''));

        return $copy;
    }
}
