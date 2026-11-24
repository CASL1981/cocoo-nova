<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Calendario laboral: el sábado hoy no es hábil. Queda configurable por si la empresa empieza a
 * trabajarlo; lo usa App\Support\BusinessDays.
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('company.saturday_is_business_day', false);
    }
};
