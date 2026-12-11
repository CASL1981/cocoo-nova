<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Calendario laboral: el sábado hoy no es hábil. Queda configurable por si la empresa empieza a
 * trabajarlo; lo usa App\Support\BusinessDays.
 */
return new class extends SettingsMigration
{
    /**
     * Crea company.saturday_is_business_day con valor inicial false: los días hábiles excluyen domingos,
     * festivos y sábados. Con true el sábado cuenta como hábil (salvo que sea festivo). Se cambia con el
     * interruptor de la pantalla Festivos (permiso holidays-update, UpdateWorkingDays).
     * Ej.: con false, 2 hábiles después del viernes 20/11/2026 = martes 24/11/2026; con true = lunes 23/11/2026.
     */
    public function up(): void
    {
        $this->migrator->add('company.saturday_is_business_day', false);
    }
};
