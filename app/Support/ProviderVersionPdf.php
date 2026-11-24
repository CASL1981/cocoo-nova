<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ProviderVersion;
use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * PDF de una versión del formato de proveedores, copia del formato físico vigente
 * (FO-300-01 persona natural, FO-300-37 persona jurídica; ver PersonType::form()).
 */
final class ProviderVersionPdf
{
    /** Relaciones que usa la vista pdf.provider-version. */
    public const RELATIONS = [
        'provider.linkages', 'contacts', 'shareholders', 'pepRelatives', 'documents', 'approvals.user:id,name,lastname',
        'department', 'municipality', 'country', 'nationality', 'birthDepartment', 'birthMunicipality', 'foreignAccountCountry',
        'economicActivity', 'employerEconomicActivity', 'verifier:id,name,lastname', 'complianceOfficer:id,name,lastname',
        'managementSigner:id,name,lastname', 'signatures',
    ];

    /**
     * Contenido del PDF. $sensitive incluye información financiera, PEP y grupo de protección;
     * sin él esas secciones salen como reservadas.
     */
    public static function render(ProviderVersion $version, bool $sensitive): string
    {
        $company = app(CompanySettings::class);

        $pdf = Pdf::loadView('pdf.provider-version', [
            'version' => $version->loadMissing(self::RELATIONS),
            'company' => $company,
            'logo' => self::logo($company),
            'sensitive' => $sensitive,
        ])->setPaper('letter');

        // "Página X de Y" del encabezado: el total solo se conoce al terminar de dibujar.
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 98, 43, 'Página: {PAGE_NUM} de {PAGE_COUNT}', $font, 6.4, [0, 0, 0]);

        return $dompdf->output();
    }

    /** Logo de Datos de la empresa embebido (DomPDF no descarga imágenes por URL), o null. */
    private static function logo(CompanySettings $company): ?string
    {
        $disk = Storage::disk('public');

        if ($company->logo_path === null || ! $disk->exists($company->logo_path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($company->logo_path).';base64,'.base64_encode((string) $disk->get($company->logo_path));
    }
}
