<?php

namespace App\Contracts;

/**
 * Implementado por cualquier modelo cuyo estado se pueda alternar en lote
 * desde un listado (botón "Activar/Desactivar"). HasBulkRowActions llama
 * a toggleStatus() sin necesitar conocer el Enum específico de cada
 * modelo — Product usa ProductStatus, otro módulo usará el suyo propio.
 */
interface HasToggleableStatus
{
    /**
     * Alterna el estado (ej. Activo ↔ Inactivo) y lo guarda. Cada modelo puede aplicar
     * reglas propias (ej. ProviderLinkage deja Pendiente una vinculación que necesita
     * aprobación al reactivarse).
     */
    public function toggleStatus(): void;
}
