<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Seeders;

use App\Enums\Status;
use Illuminate\Database\Seeder;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\FamilyMember;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use Modules\HumanResources\App\Models\WorkExperience;

/**
 * Listas de la hoja de vida del empleado que se administran en Talento Humano → Características: tipo de vivienda,
 * estado civil, parentesco, nivel educativo, modalidad académica, grupos de población especial (datos demográficos),
 * jornadas y entidades de seguridad social (EPS, pensiones, cesantías y ARL). Solo crea lo que falta: no pisa nombres ni estados editados y
 * no vuelve a crear lo eliminado.
 */
final class HrCatalogSeeder extends Seeder
{
    /** Código de la característica => [nombre, opciones]. */
    public const CATALOGS = [
        Employee::HOUSING_TYPE_CODE => ['Tipos de vivienda', ['Propia', 'Familiar', 'Arrendada', 'Pensionado(a)']],
        Employee::MARITAL_STATUS_CODE => ['Estados civiles', ['Soltero(a)', 'Casado(a)', 'Unión libre', 'Separado(a)', 'Viudo(a)']],
        FamilyMember::KINSHIP_CODE => ['Parentescos', ['Cónyuge o compañero(a)', 'Hijo(a)', 'Padre', 'Madre', 'Hermano(a)', 'Abuelo(a)',
            'Nieto(a)', 'Tío(a)', 'Sobrino(a)', 'Primo(a)', 'Suegro(a)', 'Otro']],
        AcademicRecord::EDUCATION_LEVEL_CODE => ['Niveles educativos', ['Ninguno', 'Primaria', 'Secundaria', 'Técnico', 'Tecnólogo',
            'Profesional', 'Especialización', 'Maestría', 'Doctorado', 'Curso o diplomado']],
        WorkExperience::CONTRACT_TYPE_CODE => ['Tipos de contrato', ['Término indefinido', 'Término fijo', 'Obra o labor',
            'Prestación de servicios', 'Aprendizaje', 'Ocasional o transitorio']],
        AcademicRecord::MODALITY_CODE => ['Modalidades académicas', ['Presencial', 'Virtual', 'A distancia', 'Semipresencial']],
        Employee::POPULATION_GROUP_CODE => ['Grupos de población especial', ['Protección especial constitucional', 'Persona mayor de 60 años',
            'Persona con discapacidad', 'Víctima del conflicto armado', 'Pobreza extrema', 'Población indígena',
            'Población afrodescendiente', 'Población diversa (LGBTIQ+)', 'Otra protección']],
        Contract::WORK_SCHEDULE_CODE => ['Jornadas de trabajo', ['Lunes a viernes', 'Por turnos', 'Fines de semana']],
        // Seguridad social de los contratos (fase 5): entidades iniciales; se agregan o inactivan en Características.
        ContractNovelty::EPS_CODE => ['EPS', ['Nueva EPS', 'Salud Total', 'Sanitas', 'Sura', 'Mutual Ser', 'Coosalud', 'Famisanar',
            'Compensar', 'Aliansalud', 'Savia Salud']],
        ContractNovelty::PENSION_FUND_CODE => ['Fondos de pensiones', ['Colpensiones', 'Porvenir', 'Protección', 'Colfondos', 'Skandia']],
        ContractNovelty::SEVERANCE_FUND_CODE => ['Fondos de cesantías', ['Porvenir', 'Protección', 'Colfondos', 'Skandia', 'Fondo Nacional del Ahorro']],
        ContractNovelty::ARL_CODE => ['ARL', ['Positiva', 'Sura', 'Colmena', 'Bolívar', 'AXA Colpatria', 'La Equidad', 'Alfa']],
    ];

    public function run(): void
    {
        $this->call(EvaluationLevelSeeder::class);

        foreach (self::CATALOGS as $code => [$name, $options]) {
            $characteristic = HrCharacteristic::withTrashed()->firstOrCreate(['code' => $code], ['name' => $name, 'status' => Status::Active]);

            foreach ($options as $option) {
                HrCharacteristicOption::withTrashed()->firstOrCreate(
                    ['hr_characteristic_id' => $characteristic->id, 'name' => $option],
                    ['status' => Status::Active],
                );
            }
        }
    }
}
