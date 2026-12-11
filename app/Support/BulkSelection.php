<?php

namespace App\Support;

/**
 * Límites de las acciones masivas sobre listados (trait HasRowSelection).
 */
final class BulkSelection
{
    /**
     * Máximo de registros que procesa una acción masiva con "seleccionar todos los que coinciden"
     * (selectedIds() toma como mucho estos IDs). Ejemplo: si los filtros traen 2.500 filas,
     * selectAllMatchingRows() no activa la selección y pide afinar los filtros; con 800 sí. Limita la
     * duración de la petición y el uso de memoria.
     */
    public const MAX_MATCHING = 1000;
}
