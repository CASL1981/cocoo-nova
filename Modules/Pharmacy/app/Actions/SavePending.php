<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Actions;

use App\Models\User;
use Modules\Pharmacy\App\Enums\PendingStatus;
use Modules\Pharmacy\App\Models\Pending;

/**
 * Crea o actualiza el encabezado de un pendiente.
 *
 * Al crear, el solicitante es el usuario autenticado y el estado inicia en Activo;
 * ninguno de los dos llega desde el formulario.
 * Las reglas de sede (solo Oficina Principal elige un destino distinto al suyo) las valida
 * PendingForm y los permisos PendingPolicy; aquí solo se escribe.
 */
final class SavePending
{
    /**
     * Crea el pendiente o, si llega $pending, actualiza sus datos (sin cambiar solicitante ni estado).
     *
     * @param  array<string, mixed>  $data  datos validados del formulario
     */
    public function execute(array $data, User $actor, ?Pending $pending = null): Pending
    {
        if ($pending) {
            $pending->update($data);

            return $pending;
        }

        return Pending::create([
            ...$data,
            'user_id' => $actor->id,
            'status' => PendingStatus::Active,
        ]);
    }
}
