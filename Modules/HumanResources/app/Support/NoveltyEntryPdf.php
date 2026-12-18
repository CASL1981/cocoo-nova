<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Support;

use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;

/**
 * PDF "Reporte de novedad de ingreso del funcionario" (Talento Humano, fase 5; plantilla del sistema anterior
 * doc/Novelty/entry.blade.php). Arma los datos del empleado, del contrato (cargo, sede, tipo, fechas, período de
 * prueba y salario como se firmó) y de la seguridad social de la novedad del ingreso (entryNovelty()). Firma con el
 * texto fijo "COORDINADOR DE TALENTO HUMANO" y la razón social de Datos de la empresa (decisión del 2026-12-18).
 * Lo que falte sale en blanco para completarlo a mano. Carta vertical con fecha de generación y "Página X de Y".
 */
final class NoveltyEntryPdf
{
    public static function render(Contract $contract): string
    {
        $dompdf = Pdf::loadView('humanresources::pdf.novelties.entry', self::data($contract))->setPaper('letter')->getDomPDF();
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $footer = CarbonImmutable::now()->format('d/m/Y').' - Página {PAGE_NUM} de {PAGE_COUNT}';
        $canvas->page_text($canvas->get_width() - 175, $canvas->get_height() - 34, $footer, $font, 8, [0, 0, 0]);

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
        $join = fn (?string ...$parts): string => implode(' de: ', array_filter($parts, fn (?string $part): bool => filled($part)));

        return [
            'logo' => ContractPdf::logo($company),
            'employer' => $company->legal_name,
            'worker' => [
                'name' => $employee->fullName(),
                'identification' => $join(ContractPdf::formatIdentification($contract->identification), $employee->expeditionMunicipality?->name),
                'birth' => $join($employee->birth_date?->format('d/m/Y'), $employee->birthMunicipality?->name),
                'blood_type' => $employee->blood_type?->label(),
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
                'children' => $employee->children_count,
            ],
            'labor' => [
                'position' => $contract->position_name,
                'service_point' => $contract->servicePoint->code.' · '.$contract->servicePoint->name,
                'contract_type' => $contract->contract_type->label(),
                'hiring_date' => $contract->hiring_date->format('d/m/Y'),
                'end_date' => $contract->end_date?->format('d/m/Y') ?? 'No aplica',
                'probation' => $contract->probation_days ? $contract->probation_days.' días' : null,
                'work_schedule' => $contract->work_schedule,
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

    /** Nombre del archivo: "novedad-ingreso-{identificación}-{fecha de ingreso}.pdf". */
    public static function fileName(Contract $contract): string
    {
        return 'novedad-ingreso-'.$contract->identification.'-'.$contract->hiring_date->format('Y-m-d').'.pdf';
    }
}
