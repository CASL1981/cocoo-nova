<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de contrato de trabajo (RN-08): define la plantilla del PDF (template()) con el texto legal de la empresa.
 * Término fijo exige la fecha de terminación pactada (menos de un año) y el período de prueba; obra o labor exige la
 * labor contratada.
 */
enum ContractType: string
{
    use HasLabelOptions;

    case FixedTerm = 'fixed_term';
    case Indefinite = 'indefinite';
    case IndefiniteTrust = 'indefinite_trust';
    case WorkLabor = 'work_labor';

    public function label(): string
    {
        return match ($this) {
            self::FixedTerm => 'Término fijo inferior a un año',
            self::Indefinite => 'Término indefinido',
            self::IndefiniteTrust => 'Término indefinido (dirección, confianza y manejo)',
            self::WorkLabor => 'Obra o labor',
        };
    }

    /** Vista del PDF del contrato: humanresources::pdf.contracts.{valor} (ej. pdf.contracts.fixed_term). */
    public function template(): string
    {
        return 'humanresources::pdf.contracts.'.$this->value;
    }
}
