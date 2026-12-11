<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ProviderPurchaseStatus;

/**
 * Resultado de ProviderPurchaseRules::evaluate(): estado, mensaje para el usuario y motivo
 * que se guarda al marcar el proveedor como "FO-300-01 requerido".
 *
 * Objeto inmutable (readonly). Según el estado:
 * - Allowed: sin mensaje ni motivo (null).
 * - Blocked: mensaje con la causa (vinculación no activa o formato vencido); sin motivo.
 * - FormRequired: mensaje de alerta y motivo corto (ej. "Orden de $3.500.000") para
 *   ProviderPurchaseRules::markFormRequired().
 */
final readonly class ProviderPurchaseCheck
{
    /**
     * @param  ProviderPurchaseStatus  $status  Resultado de la regla.
     * @param  ?string  $message  Texto para mostrar al usuario; null cuando se permite sin alerta.
     * @param  ?string  $reason  Motivo a guardar en la vinculación; solo con FormRequired.
     */
    public function __construct(
        public ProviderPurchaseStatus $status,
        public ?string $message = null,
        public ?string $reason = null,
    ) {}
}
