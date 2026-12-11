<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de PEP del formato de persona natural (FO-300-01 V10, casilla "TIPO DE PEP").
 *
 * Solo se pide (columna provider_versions.pep_type) cuando el proveedor natural se declara PEP;
 * en jurídica no existe la casilla y queda nula.
 */
enum PepType: string
{
    use HasLabelOptions;

    // Cargo público en Colombia.
    case National = 'national';
    // Cargo público en otro país.
    case Foreign = 'foreign';
    // Directivo de una organización internacional.
    case InternationalOrganization = 'international_organization';
    // Persona con reconocimiento público u otra condición que el formato asimila a PEP.
    case PublicRecognition = 'public_recognition';

    /** Texto literal de la opción en el formulario y el PDF. */
    public function label(): string
    {
        return match ($this) {
            self::National => 'PEP nacional',
            self::Foreign => 'PEP extranjera',
            self::InternationalOrganization => 'PEP de organización internacional',
            self::PublicRecognition => 'PEP por reconocimiento público / otra condición aplicable',
        };
    }
}
