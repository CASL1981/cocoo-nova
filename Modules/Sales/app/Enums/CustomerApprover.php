<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\ProviderScope;
use App\Models\Process;

/**
 * Quién aprueba la vinculación o actualización de un cliente (nota del formato FO-300-14 / FO-300-36):
 * - Dirección Comercial: cliente no asociado y no PEP.
 * - Gerencia: cliente no asociado considerado PEP, previa verificación del oficial de cumplimiento.
 * - Consejo de Administración: cliente asociado (siempre PEP) por acta; firma la Gerencia en su nombre y se
 *   registran el número y la fecha del acta.
 *
 * Se fija al enviar el formato a verificación (CustomerWorkflow::submit) con forVersion().
 */
enum CustomerApprover: string
{
    use HasLabelOptions;

    case Commercial = 'commercial';
    case Management = 'management';
    case Council = 'council';

    public function label(): string
    {
        return match ($this) {
            self::Commercial => 'Dirección Comercial',
            self::Management => 'Gerencia',
            self::Council => 'Consejo de Administración (acta)',
        };
    }

    /** Proceso cuyo director (o reemplazo vigente) firma: Comercial, o Gerencia también por el Consejo. */
    public function processName(): string
    {
        return $this === self::Commercial ? ProviderScope::Commercial->processName() : Process::GENERAL_MANAGEMENT;
    }

    /** La firma es de Gerencia: aplica el modo físico / en el sistema de Datos de la empresa. */
    public function isManagement(): bool
    {
        return $this !== self::Commercial;
    }

    /** Asociado → Consejo; PEP → Gerencia; los demás → Dirección Comercial. */
    public static function for(bool $isAssociate, bool $isPep): self
    {
        return match (true) {
            $isAssociate => self::Council,
            $isPep => self::Management,
            default => self::Commercial,
        };
    }
}
