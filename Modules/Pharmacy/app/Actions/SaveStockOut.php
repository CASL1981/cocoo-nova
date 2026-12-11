<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Actions;

use App\Enums\Status;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Crea o actualiza un agotado.
 *
 * Punto único de escritura: en la fase 5 aquí se reevaluarán las líneas
 * de solicitud afectadas por el agotado.
 */
final class SaveStockOut
{
    /**
     * Crea el agotado o, si llega $stockOut, actualiza el recibido.
     *
     * Los ítems de pendiente solo consultan los agotados activos al guardarse (SavePendingItem):
     * crear o inactivar un agotado aquí no cambia los ítems ya registrados.
     *
     * @param  array<string, mixed>  $data  datos validados de StockOutForm::payload()
     */
    public function execute(array $data, ?StockOut $stockOut = null): StockOut
    {
        // Un genérico tiene como máximo un agotado activo. El estado vacío al crear es Activo (valor por defecto).
        $status = $data['status'] ?? ($stockOut !== null ? $stockOut->status : Status::Active);
        $genericCode = (string) ($data['generic_code'] ?? $stockOut?->generic_code);
        $active = ($status instanceof Status ? $status : Status::tryFrom((string) $status)) === Status::Active;

        if ($active && ! $stockOut?->trashed() && StockOut::activeExistsFor($genericCode, $stockOut?->id)) {
            throw ValidationException::withMessages([
                'generic_code' => "Ya existe un agotado activo para el código genérico {$genericCode}: inactívelo antes de activar otro.",
            ]);
        }

        if ($stockOut) {
            $stockOut->update($data);

            return $stockOut;
        }

        return StockOut::create($data);
    }
}
