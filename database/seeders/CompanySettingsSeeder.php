<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Settings\CompanySettings;
use Illuminate\Database\Seeder;

/**
 * Datos de contacto de la empresa, representante legal y oficial de cumplimiento principal. Corre después de
 * UserSeeder y ProcessDirectorSeeder (el oficial se busca por identificación entre los usuarios cargados).
 *
 * Los datos públicos de la empresa (dirección, teléfono, correo y web, los mismos de su página) están en CONTACT.
 * Los datos de personas (representante legal y cédula del oficial) NO van en el código porque el repositorio es
 * público (2026-12-22): se leen de la hoja company_settings de database/DB.xlsx (columnas field y value, campos
 * de PERSONAL_FIELDS). Sin la hoja quedan vacíos y Reglas de negocio avisa que faltan.
 *
 * Solo llena lo que está vacío (2026-12-10): lo editado en Datos de la empresa se conserva aunque se vuelva a
 * correr. El suplente, el logo y los demás parámetros no se tocan.
 */
final class CompanySettingsSeeder extends Seeder
{
    /** Hoja de DB.xlsx con los datos de personas. */
    public const SHEET = 'company_settings';

    /** Datos públicos de contacto que se imprimen en los PDF y en los correos. */
    private const CONTACT = [
        'address' => 'CALLE 28A # 23 03 BRR SAN JOSE',
        'city' => 'Montería',
        'phone' => '3146719816',
        'email' => 'secretaria@coodescor.org.co',
        'website' => 'https://coodescor.org.co',
    ];

    /** Campos que admite la hoja company_settings (field => descripción para los avisos). */
    public const PERSONAL_FIELDS = [
        'legal_representative_name' => 'nombre del representante legal',
        'legal_representative_identification' => 'identificación del representante legal',
        'legal_representative_expedition_place' => 'lugar de expedición del documento del representante legal',
        'compliance_officer_identification' => 'identificación del oficial de cumplimiento principal',
    ];

    /**
     * Fija el contacto, el representante legal y el oficial. Si falta la hoja o el usuario del oficial no existe
     * solo avisa por consola: sin oficial, los proveedores PEP no tienen quién dé el visto bueno hasta asignarlo.
     */
    public function run(CompanySettings $settings): void
    {
        $values = [...self::CONTACT, ...$this->personalValues()];
        $officerIdentification = $values['compliance_officer_identification'] ?? null;
        unset($values['compliance_officer_identification']);

        foreach ($values as $field => $value) {
            if (blank($settings->{$field})) {
                $settings->{$field} = $value;
            }
        }

        if ($settings->compliance_officer_id === null && $officerIdentification !== null) {
            $officer = User::query()->where('identification', $officerIdentification)->value('id');

            if ($officer === null) {
                $this->command->warn("No existe el usuario {$officerIdentification}: el oficial de cumplimiento queda sin asignar.");
            } else {
                $settings->compliance_officer_id = (int) $officer;
            }
        }

        $settings->save();
    }

    /**
     * Valores de la hoja company_settings: solo los campos de PERSONAL_FIELDS con valor.
     *
     * @return array<string, string>
     */
    private function personalValues(): array
    {
        if (! DatabaseWorkbook::exists() || ! DatabaseWorkbook::hasSheet(self::SHEET)) {
            $this->command->warn('DB.xlsx no tiene la hoja '.self::SHEET.': representante legal y oficial de cumplimiento quedan sin asignar.');

            return [];
        }

        $values = [];

        foreach (DatabaseWorkbook::rows(self::SHEET) as $line => $row) {
            $field = trim((string) ($row['field'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));

            if (! array_key_exists($field, self::PERSONAL_FIELDS)) {
                $this->command->warn(self::SHEET.", fila {$line}: campo \"{$field}\" desconocido, se omite.");

                continue;
            }

            if ($value !== '') {
                $values[$field] = $value;
            }
        }

        return $values;
    }
}
