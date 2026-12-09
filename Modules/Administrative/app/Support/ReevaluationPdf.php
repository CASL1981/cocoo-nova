<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Settings\CompanySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Modules\Administrative\App\Enums\ReevaluationResult;
use Modules\Administrative\App\Models\Reevaluation;

/**
 * PDF de la reevaluación de proveedores, copia del formato FO-400-38 versión 4 (hoja "2026" de
 * doc/evalución proveedores/FO-400-38 07-2026 OASIS - Reevaluacion.xls): encabezado, criterios de desempeño, tabla de
 * calificación (escala obtenida, peso, puntaje real y máximo), resultado con sus rangos, criterios condicionados y
 * observaciones. Marca "BORRADOR" mientras no esté finalizada.
 */
final class ReevaluationPdf
{
    /** Relaciones que usa la vista del PDF (proveedor, criterios calificados y quién finalizó), cargadas de una vez. */
    public const RELATIONS = ['linkage.provider:id,name,identification', 'items', 'finalizer:id,name,lastname'];

    /**
     * Genera el PDF en tamaño carta y devuelve su contenido binario. La calificación se calcula al imprimir con
     * Reevaluation::grade(): Σ(escala obtenida × peso) ÷ Σ(peso × escala máxima) × 100, y se muestra junto a todos los
     * rangos de ReevaluationResult (> 70 Aprobado, > 60 Condicional, ≤ 60 Suspendido). Si falta calificar algún
     * criterio, la calificación llega en null (Borrador incompleto).
     */
    public static function render(Reevaluation $reevaluation): string
    {
        $company = app(CompanySettings::class);
        $reevaluation->loadMissing(self::RELATIONS);

        return Pdf::loadView('administrative::pdf.reevaluation', [
            'reevaluation' => $reevaluation,
            'company' => $company,
            'logo' => self::logo($company),
            'form' => Reevaluation::FORM,
            'grade' => Reevaluation::grade($reevaluation->items),
            'results' => ReevaluationResult::cases(),
        ])->setPaper('letter')->output();
    }

    /**
     * Nombre del archivo: año y nombre del proveedor en formato slug (ej. "reevaluacion-2026-oasis.pdf"). Requiere la
     * relación linkage.provider cargada (la carga diferida está prohibida fuera de producción).
     */
    public static function fileName(Reevaluation $reevaluation): string
    {
        // loadMissing: quien llama puede traer la reevaluación sin el proveedor (carga diferida prohibida).
        $reevaluation->loadMissing('linkage.provider');

        return 'reevaluacion-'.$reevaluation->year.'-'.str($reevaluation->linkage->provider->name)->slug().'.pdf';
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
