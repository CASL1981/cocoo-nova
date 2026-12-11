<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de persona de un tercero: define qué variante del formato FO-300-01 se diligencia.
 */
enum PersonType: string
{
    use HasLabelOptions;

    // Persona natural: formato FO-300-01 v10 (2 páginas).
    case Natural = 'natural';
    // Persona jurídica (incluye uniones temporales): formato FO-300-37 v11 (3 páginas).
    case Legal = 'legal';

    /** Texto del tipo de persona en selects, detalle y PDF. */
    public function label(): string
    {
        return match ($this) {
            self::Natural => 'Persona natural',
            self::Legal => 'Persona jurídica',
        };
    }

    /**
     * Tipos de documento válidos para identificar a un tercero de este tipo.
     * Natural: los de personas (RC, CC, TI, CE, PAS). Jurídica: NIT o unión temporal.
     *
     * @return list<IdentityDocumentType>
     */
    public function documentTypes(): array
    {
        return match ($this) {
            self::Natural => IdentityDocumentType::forPeople(),
            self::Legal => [IdentityDocumentType::Nit, IdentityDocumentType::TemporaryUnion],
        };
    }

    /**
     * Encabezado del formato físico vigente que reproduce el PDF (doc/FO-300-01 ... NATURAL V10 y
     * doc/FO-300-37 ... JURÍDICA V11). Al publicar Calidad una nueva versión se actualiza aquí.
     * El código también es el prefijo del nombre del PDF (pdfFileName()).
     *
     * @return array{code: string, version: int, issued_on: string, title: string}
     */
    public function form(): array
    {
        return match ($this) {
            self::Natural => ['code' => 'FO-300-01', 'version' => 10, 'issued_on' => '07/09/2026', 'title' => 'VINCULACIÓN Y ACTUALIZACIÓN PERSONA NATURAL'],
            self::Legal => ['code' => 'FO-300-37', 'version' => 11, 'issued_on' => '07/09/2026', 'title' => 'VINCULACIÓN / ACTUALIZACIÓN DATOS PERSONA JURÍDICA'],
        };
    }

    /**
     * Nivel de riesgo según el formato: todo PEP es Alto; si no, natural Medio y jurídica Bajo.
     * Ej.: jurídica no PEP → Bajo; natural PEP → Alto. Lo usa SaveProviderVersion al guardar.
     */
    public function riskLevel(bool $isPep): RiskLevel
    {
        if ($isPep) {
            return RiskLevel::High;
        }

        return $this === self::Natural ? RiskLevel::Medium : RiskLevel::Low;
    }
}
