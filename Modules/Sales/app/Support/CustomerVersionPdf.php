<?php

declare(strict_types=1);

namespace Modules\Sales\App\Support;

use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * PDF de una versión del formato de clientes, copia de los formatos vigentes FO-300-14 v15 (persona natural) y
 * FO-300-36 v5 (persona jurídica), doc/Clientes/*.xlsx, con el sello de las firmas electrónicas.
 */
final class CustomerVersionPdf
{
    /** Relaciones que usa la vista sales::pdf.customer-version (de los firmantes solo id, nombre y apellido). */
    public const RELATIONS = [
        'customer.seller:id,name,lastname', 'contacts', 'shareholders', 'pepRelatives', 'documents', 'signatures',
        'department', 'municipality', 'country', 'nationality', 'birthDepartment', 'birthMunicipality', 'foreignAccountCountry',
        'economicActivity', 'verifier:id,name,lastname', 'complianceOfficer:id,name,lastname', 'approverUser:id,name,lastname',
    ];

    /**
     * Bytes del PDF (tamaño carta). $sensitive incluye la información financiera y PEP; sin él esas secciones salen
     * como reservadas. Quien llama lo decide con CustomerPolicy::viewSensitive.
     */
    public static function render(CustomerVersion $version, bool $sensitive): string
    {
        $company = app(CompanySettings::class);

        $pdf = Pdf::loadView('sales::pdf.customer-version', [
            'version' => $version->loadMissing(self::RELATIONS),
            'company' => $company,
            'logo' => self::logo($company),
            'sensitive' => $sensitive,
        ])->setPaper('letter');

        // "Página X de Y" del encabezado: el total solo se conoce al terminar de dibujar (misma posición que el FO-300-01).
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 98, 43, 'Página: {PAGE_NUM} de {PAGE_COUNT}', $font, 6.4, [0, 0, 0]);

        return $dompdf->output();
    }

    /** Logo de Datos de la empresa embebido como data URI (DomPDF no descarga imágenes por URL), o null. */
    private static function logo(CompanySettings $company): ?string
    {
        $disk = Storage::disk('public');

        if ($company->logo_path === null || ! $disk->exists($company->logo_path)) {
            return null;
        }

        return 'data:'.$disk->mimeType($company->logo_path).';base64,'.base64_encode((string) $disk->get($company->logo_path));
    }
}
