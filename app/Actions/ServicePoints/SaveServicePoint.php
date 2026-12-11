<?php

namespace App\Actions\ServicePoints;

use App\Models\ServicePoint;

/**
 * Crea o actualiza un ServicePoint. Sin reglas de negocio adicionales por
 * ahora (a diferencia de SaveUser, que maneja clave temporal y foto).
 */
final class SaveServicePoint
{
    /**
     * Crea o actualiza un ServicePoint.
     *
     * La sede con código ServicePoint::HEADQUARTERS_CODE ("1") es la Oficina Principal,
     * que en Farmacia abarca todas las sedes; la abreviatura (única) encabeza las columnas
     * de los consolidados.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?ServicePoint $servicePoint = null): ServicePoint
    {
        $servicePoint ??= new ServicePoint;
        $servicePoint->fill($data)->save();

        return $servicePoint;
    }
}
