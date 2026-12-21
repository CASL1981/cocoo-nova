<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Support;

use App\Models\GeographicLocation;
use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Modules\HumanResources\App\Enums\Gender;
use Modules\HumanResources\App\Models\Contract;

/**
 * PDF del contrato de trabajo (Talento Humano, fase 4): la plantilla depende del tipo (ContractType::template()) y
 * conserva el texto legal de las 4 plantillas del sistema anterior. Ningún dato de la empresa está escrito a mano:
 * razón social, NIT, ciudad y representante legal salen de Datos de la empresa (decisión del 2026-12-18). Carta
 * vertical con "Página X de Y" al pie. Formato, textos y forma de escribir fechas y valores revisados contra los
 * contratos reales firmados (doc/Contracts, 2026-12-21): fechas "03 de NOVIEMBRE de 2026", salario "$ 1.750.905".
 */
final class ContractPdf
{
    /** Meses en mayúscula, como los escriben los contratos reales ("03 de NOVIEMBRE de 2026"). */
    private const MONTHS = [
        1 => 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE',
    ];

    /** Relaciones del contrato que usa la plantilla (empleado con sus ciudades, sede y ciudad de trabajo). */
    public const RELATIONS = [
        'employee.expeditionMunicipality', 'employee.residenceMunicipality', 'employee.birthMunicipality',
        'servicePoint:id,code,name', 'workMunicipality',
    ];

    /** Genera el PDF y devuelve su contenido binario. */
    public static function render(Contract $contract): string
    {
        $dompdf = Pdf::loadView($contract->contract_type->template(), self::data($contract))->setPaper('letter')->getDomPDF();
        $dompdf->render();

        // El total de páginas solo se conoce al terminar de dibujar: se escribe al pie, a la derecha.
        $canvas = $dompdf->getCanvas();
        // Debajo de la línea roja del pie y alineado a su final, en cursiva como en Word.
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'italic');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 46, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 8, [0, 0, 0]);

        return (string) $dompdf->output();
    }

    /**
     * Datos de la plantilla. Lo que falte (ej. sin representante legal en Datos de la empresa) sale como una línea en
     * blanco para completarlo a mano.
     *
     * @return array<string, mixed>
     */
    public static function data(Contract $contract): array
    {
        // load() y no loadMissing(): la pantalla puede traer al empleado con pocas columnas (ej. el detalle carga
        // employee:id,status) y el PDF necesita su registro completo (dirección, teléfono, nacimiento, expedición).
        $contract->load(self::RELATIONS);
        $company = app(CompanySettings::class);
        $employee = $contract->employee;
        $blank = '____________________';

        return [
            'contract' => $contract,
            'logo' => self::logo($company),
            'employer' => $company->legal_name,
            'nit' => self::formatNit($company->nit),
            // En el bloque de datos la ciudad va en mayúscula; en el cierre ("en la ciudad de Montería") como se guardó.
            'hiringCity' => mb_strtoupper($company->city ?: $blank),
            'closingCity' => $company->city ?: $blank,
            'representative' => [
                'name' => $company->legal_representative_name ?: $blank,
                'identification' => $company->legal_representative_identification ?: $blank,
                'expedition_place' => $company->legal_representative_expedition_place ?: $blank,
                'title' => $company->legal_representative_title ?: 'Representante legal',
            ],
            'worker' => [
                // Dirección, barrio y ciudad en mayúscula: "CR 14 5B-5 MOCARÍ, MONTERÍA".
                'address' => mb_strtoupper(implode(', ', array_filter([
                    $employee->address, $employee->neighborhood, self::cityName($employee->residenceMunicipality),
                ]))) ?: $blank,
                'phone' => $employee->mobile_phone ?: '',
                'birth_place' => mb_strtoupper(self::cityName($employee->birthMunicipality) ?? $blank),
                'birth_date' => self::longDate($employee->birth_date) ?? $blank,
                'expedition_place' => self::cityName($employee->expeditionMunicipality) ?? $blank,
            ],
            'identification' => self::formatIdentification($contract->identification),
            'salary' => self::money($contract->salary),
            // Como en los contratos reales: solo el nombre de la sede (ej. "FARMACIA COODESCOR 24 MONTELÍBANO").
            'workPlace' => mb_strtoupper($contract->servicePoint->name),
            'term' => $contract->termLabel() ?? $blank,
            'hiringDate' => self::longDate($contract->hiring_date),
            'endDate' => self::longDate($contract->end_date) ?? $blank,
            // Labores del término fijo en un solo párrafo, como en Word (una función por línea en el formulario).
            'functions' => trim((string) preg_replace('/\s*\R\s*/u', ' ', (string) $contract->functions)),
            'contractedWord' => $employee->gender === Gender::Female ? 'CONTRATADA' : 'CONTRATADO',
        ];
    }

    /** Nombre del archivo: "contrato-{identificación}-{fecha de ingreso}.pdf" (ej. contrato-1012345678-2026-02-01.pdf). */
    public static function fileName(Contract $contract): string
    {
        return 'contrato-'.$contract->identification.'-'.$contract->hiring_date->format('Y-m-d').'.pdf';
    }

    /** Monto como en los contratos reales: 1750905 → "$ 1.750.905". */
    public static function money(int $value): string
    {
        return '$ '.number_format($value, 0, ',', '.');
    }

    /** Fecha como en los contratos reales: 2026-11-03 → "03 de NOVIEMBRE de 2026"; null si no hay fecha. */
    public static function longDate(?CarbonInterface $date): ?string
    {
        return $date === null ? null : sprintf('%02d de %s de %d', $date->day, self::MONTHS[$date->month], $date->year);
    }

    /** Cédula con puntos de miles si es numérica: 1012345678 → "1.012.345.678"; otra (ej. pasaporte) tal cual. */
    public static function formatIdentification(string $identification): string
    {
        return ctype_digit($identification) ? number_format((int) $identification, 0, ',', '.') : $identification;
    }

    /**
     * NIT con puntos y dígito de verificación. Datos de la empresa guarda el NIT sin DV: si no lo trae se calcula
     * con el módulo 11 de la DIAN. Ej.: "812001561" → "812.001.561-0"; "812001561-0" → "812.001.561-0".
     */
    public static function formatNit(string $nit): string
    {
        [$number, $digit] = array_pad(explode('-', trim($nit), 2), 2, null);
        $digit ??= ctype_digit($number) ? (string) self::verificationDigit($number) : null;

        return self::formatIdentification($number).($digit !== null ? "-{$digit}" : '');
    }

    /** Dígito de verificación de la DIAN (módulo 11 con los pesos primos 3, 7, 13… de derecha a izquierda). */
    public static function verificationDigit(string $number): int
    {
        $weights = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
        $sum = 0;

        foreach (array_reverse(str_split($number)) as $position => $char) {
            $sum += (int) $char * ($weights[$position] ?? 0);
        }

        $remainder = $sum % 11;

        return $remainder > 1 ? 11 - $remainder : $remainder;
    }

    /** Nombre de la ciudad, o null: las ciudades del empleado son opcionales en la base (importación sin datos personales). */
    private static function cityName(?GeographicLocation $city): ?string
    {
        return $city?->name;
    }

    /** Logo de Datos de la empresa embebido (DomPDF no descarga imágenes por URL), o null. */
    public static function logo(CompanySettings $company): ?string
    {
        $disk = Storage::disk('public');

        if ($company->logo_path === null || ! $disk->exists($company->logo_path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($company->logo_path).';base64,'.base64_encode((string) $disk->get($company->logo_path));
    }
}
