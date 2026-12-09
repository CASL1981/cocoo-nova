<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Punto único de escritura de los parámetros del proceso de requisiciones. Cambiar la frecuencia o el día
 * de corte no modifica los períodos ya creados: solo los que se generen después.
 */
final class UpdateAdministrativeSettings
{
    public function __construct(private readonly AdministrativeSettings $settings) {}

    /**
     * Guarda los parámetros recibidos (solo las claves presentes en `$data`; las demás conservan su valor).
     *
     * @param  array<string, mixed>  $data
     * @return AdministrativeSettings los parámetros ya guardados
     */
    public function execute(array $data): AdministrativeSettings
    {
        $this->settings->fill($data)->save();

        return $this->settings;
    }
}
