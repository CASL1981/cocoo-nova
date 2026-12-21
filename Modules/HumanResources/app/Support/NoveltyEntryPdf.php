<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Support;

use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;

/**
 * PDF "Reporte de novedad de ingreso del funcionario" (Talento Humano, fase 5; plantilla del sistema anterior
 * doc/Novelty/entry.blade.php). Arma los datos del empleado, del contrato (cargo, sede, tipo, fechas, período de
 * prueba y salario como se firmó) y de la seguridad social de la novedad del ingreso (entryNovelty()). Firma con el
 * texto fijo "COORDINADOR DE TALENTO HUMANO" y la razón social de Datos de la empresa (decisión del 2026-12-18).
 * Lo que falte sale en blanco para completarlo a mano. Una hoja carta como el formato definido (doc/Novelty, revisado el
 * 2026-12-21), con la fecha de generación ("miércoles, 16 de diciembre de 2026") a la izquierda y "Página X de Y" a la
 * derecha del pie.
 */
final class NoveltyEntryPdf
{
    public static function render(Contract $contract): string
    {
        $dompdf = Pdf::loadView('humanresources::pdf.novelties.entry', self::data($contract))->setPaper('letter')->getDomPDF();
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(37, $canvas->get_height() - 36, self::generatedOn(CarbonImmutable::now()), $font, 7, [0, 0, 0]);
        $canvas->page_text($canvas->get_width() - 120, $canvas->get_height() - 36, 'Página {PAGE_NUM} de {PAGE_COUNT}', $font, 7, [0, 0, 0]);

        return (string) $dompdf->output();
    }

    /**
     * Novedad del ingreso: la primera del contrato por fecha de inicio (ninguna empieza antes del ingreso), sin contar
     * las eliminadas; null si el contrato no tiene novedades.
     */
    public static function entryNovelty(Contract $contract): ?ContractNovelty
    {
        return ContractNovelty::query()->where('contract_id', $contract->id)->orderBy('starts_on')->orderBy('id')->first();
    }

    /** @return array<string, mixed> */
    public static function data(Contract $contract): array
    {
        $contract->load(['employee.expeditionMunicipality', 'employee.birthMunicipality', 'employee.residenceMunicipality.parent', 'servicePoint:id,code,name']);
        $employee = $contract->employee;
        $novelty = self::entryNovelty($contract);
        $company = app(CompanySettings::class);
        $city = $employee->residenceMunicipality;

        return [
            'logo' => ContractPdf::logo($company),
            // Foto del empleado (Talento Humano → Empleados), incrustada; sin foto, el recuadro queda para pegarla.
            'photo' => $employee->photoDataUri(),
            'employer' => $company->legal_name,
            'worker' => [
                'name' => $employee->fullName(),
                'identification' => ContractPdf::formatIdentification($contract->identification),
                'identification_place' => $employee->expeditionMunicipality?->name,
                'birth_date' => $employee->birth_date?->format('d/m/Y'),
                'birth_place' => $employee->birthMunicipality?->name,
                'blood_type' => $employee->blood_type?->label(),
                // El empleado no guarda teléfono fijo: el recuadro queda en blanco como en el formato.
                'landline' => null,
                'mobile_phone' => $employee->mobile_phone,
                'other_phone' => $employee->emergency_phone,
                'email' => $employee->email,
            ],
            'residence' => [
                'address' => $employee->address,
                'neighborhood' => $employee->neighborhood,
                'city' => $city?->name,
                'department' => $city?->parent?->name,
                'stratum' => $employee->stratum !== null ? 'Estrato '.$employee->stratum : null,
                'housing_type' => $employee->housing_type,
                'marital_status' => $employee->marital_status,
                'children' => $employee->children_count === 0 ? 'Ninguno' : $employee->children_count,
            ],
            'labor' => [
                'position' => $contract->position_name,
                'service_point' => $contract->servicePoint->name,
                'contract_type' => self::contractTitle($contract->contract_type),
                'hiring_date' => $contract->hiring_date->format('d/m/Y'),
                'end_date' => $contract->end_date?->format('d/m/Y'),
                'probation' => self::probationLabel($contract->probation_days),
                'salary' => ContractPdf::money($contract->salary),
            ],
            'security' => [
                'eps' => $novelty?->eps,
                'arl' => $novelty?->arl,
                'risk' => $novelty?->arl_risk_level->label(),
                'pension' => $novelty?->pension_fund,
                'severance' => $novelty === null ? null : ($novelty->severance_fund ?? 'Sin fondo de cesantías'),
            ],
        ];
    }

    /** Tipo de contratación como lo escribe el formato: "Contrato individual de trabajo a término indefinido". */
    public static function contractTitle(ContractType $type): string
    {
        return 'Contrato individual de trabajo '.match ($type) {
            ContractType::FixedTerm => 'a término fijo inferior a un año',
            ContractType::Indefinite => 'a término indefinido',
            ContractType::IndefiniteTrust => 'a término indefinido de manejo y confianza',
            ContractType::WorkLabor => 'por labor contratada',
        };
    }

    /** Período de prueba en meses cuando son meses completos (60 → "2 meses", 30 → "1 mes"); si no, en días. */
    public static function probationLabel(?int $days): ?string
    {
        if (! $days) {
            return null;
        }

        if ($days % 30 === 0) {
            $months = intdiv($days, 30);

            return $months === 1 ? '1 mes' : "{$months} meses";
        }

        return "{$days} días";
    }

    /** Fecha de generación como en el formato: "miércoles, 16 de diciembre de 2026". */
    public static function generatedOn(CarbonImmutable $date): string
    {
        return $date->settings(['locale' => 'es'])->translatedFormat('l, d \d\e F \d\e Y');
    }

    /** Nombre del archivo: "novedad-ingreso-{identificación}-{fecha de ingreso}.pdf". */
    public static function fileName(Contract $contract): string
    {
        return 'novedad-ingreso-'.$contract->identification.'-'.$contract->hiring_date->format('Y-m-d').'.pdf';
    }
}
