<?php

namespace App\Actions\Imports;

/**
 * Resultado de una importación: si hay errores no se guardó ningún registro.
 */
final readonly class ImportResult
{
    /**
     * @param  int  $created  Registros nuevos guardados.
     * @param  int  $updated  Registros existentes (misma clave, incluidos eliminados) actualizados.
     * @param  list<string>  $errors  Mensajes "Fila N: ..." (máximo 100 más una línea de resumen).
     */
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public array $errors = [],
    ) {}

    /** Verdadero si hubo al menos un error; en ese caso created y updated valen 0. */
    public function failed(): bool
    {
        return $this->errors !== [];
    }
}
