<?php

declare(strict_types=1);

namespace App\Actions\Holidays;

use App\Settings\CompanySettings;

/**
 * Calendario laboral (Configuración → Festivos): define si el sábado cuenta como día hábil.
 * Punto único de escritura de CompanySettings::saturday_is_business_day, que usa BusinessDays.
 * El cambio aplica a los cálculos que se hagan desde ese momento; no recalcula fechas ya guardadas.
 */
final class UpdateWorkingDays
{
    public function __construct(private readonly CompanySettings $settings) {}

    /**
     * Guarda el interruptor "El sábado es día hábil" (valor inicial: falso).
     *
     * Con falso, BusinessDays excluye sábados, domingos y festivos; con verdadero solo
     * domingos y festivos. Permiso: holidays-update (lo valida la pantalla).
     */
    public function execute(bool $saturdayIsBusinessDay): void
    {
        $this->settings->saturday_is_business_day = $saturdayIsBusinessDay;
        $this->settings->save();
    }
}
