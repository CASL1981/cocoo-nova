<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipos de documento de identificación usados en el formato FO-300-01 (hoja "Criterios").
 *
 * El valor guardado es la sigla del documento (RC, CC, NIT...). Cada sección del formato solo
 * admite un subconjunto: ver forPeople(), forLegalRepresentative(), forShareholders() y
 * PersonType::documentTypes() para el propio proveedor.
 */
enum IdentityDocumentType: string
{
    use HasLabelOptions;

    // Menores de 7 años (en la práctica, familiares PEP).
    case CivilRegistry = 'RC';
    // Documento usual de un colombiano mayor de edad.
    case CitizenshipCard = 'CC';
    // Menores entre 7 y 17 años.
    case IdentityCard = 'TI';
    // Extranjero residente en Colombia.
    case ForeignerId = 'CE';
    case Passport = 'PAS';
    // Persona jurídica (el DV se guarda aparte; la identificación va sin él).
    case Nit = 'NIT';
    // Unión temporal o consorcio que se vincula como persona jurídica.
    case TemporaryUnion = 'UT';

    /** Texto que se muestra en selects, detalle y PDF (incluye la sigla entre paréntesis). */
    public function label(): string
    {
        return match ($this) {
            self::CivilRegistry => 'Registro civil (RC)',
            self::CitizenshipCard => 'Cédula de ciudadanía (CC)',
            self::IdentityCard => 'Tarjeta de identidad (TI)',
            self::ForeignerId => 'Cédula de extranjería (CE)',
            self::Passport => 'Pasaporte (PAS)',
            self::Nit => 'NIT',
            self::TemporaryUnion => 'Unión temporal',
        };
    }

    /**
     * Documentos de personas naturales (proveedor natural y familiares PEP): todos menos NIT y UT.
     *
     * @return list<self>
     */
    public static function forPeople(): array
    {
        return [self::CivilRegistry, self::CitizenshipCard, self::IdentityCard, self::ForeignerId, self::Passport];
    }

    /**
     * Documentos del representante legal de una persona jurídica (puede ser otra persona jurídica: NIT).
     * Excluye RC y TI porque un representante legal debe ser mayor de edad.
     *
     * @return list<self>
     */
    public static function forLegalRepresentative(): array
    {
        return [self::CitizenshipCard, self::ForeignerId, self::Passport, self::Nit];
    }

    /**
     * Documentos de accionistas y consorciados: personas naturales o jurídicas.
     * Un accionista con NIT exige además los datos de su representante legal (ProviderShareholderForm).
     *
     * @return list<self>
     */
    public static function forShareholders(): array
    {
        return [...self::forPeople(), self::Nit];
    }
}
