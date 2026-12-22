<?php

declare(strict_types=1);

namespace Modules\Sales\App\Support;

use App\Enums\PersonType;
use App\Settings\CompanySettings;

/**
 * Textos de la sección 5 "Declaraciones y autorizaciones" de los formatos de clientes FO-300-14 v15 (natural) y
 * FO-300-36 v5 (jurídica), con la ortografía corregida. Se muestran completos al pasar el mouse por el ícono de
 * cada declaración (formulario y detalle).
 *
 * Diferencia por tipo de persona: la autorización de centrales de riesgo solo existe en el formato jurídico.
 * ":company", ":website" y ":address" se toman de Datos de la empresa (ningún formato escribe el nombre a mano);
 * el correo de tratamiento de datos (contratacion@) es el que trae el formato en ambos tipos.
 */
final class CustomerDeclarations
{
    private const DATA_EMAIL = 'contratacion@coodescor.org.co';

    private const TRUTHFULNESS = 'Certifico que toda la información suministrada en este formato es verídica y autorizo a :company para que la verifique ante cualquier persona natural o jurídica, pública o privada, sin limitación alguna; y declaro que estoy informado de mi obligación de actualizar o confirmar la información suministrada una vez al año o cuando lo amerite.';

    private const DATA_PROCESSING = 'De acuerdo con la Ley Estatutaria 1581 de 2012 sobre protección de datos personales y normas que la reglamenten, autorizo, como titular de los datos, que éstos sean incorporados en una base de datos responsabilidad de :company, siendo tratados con la finalidad de mantener, desarrollar y controlar la presente relación contractual y con base a la política de tratamiento de datos personales, a la cual podré tener acceso en la página web :website o a través del correo electrónico :email. Asimismo, declaro haber sido informado de que puedo ejercitar los derechos de acceso, corrección, supresión, revocación o reclamo por infracción sobre mis datos, mediante escrito dirigido a :company a la dirección de correo electrónico :email indicando en el asunto el derecho que desea ejercitar, o mediante correo ordinario remitido a la dirección :address.';

    private const INFORMATION_RECEIVED = 'Declaro que he recibido de manera clara y oportuna información sobre las políticas comerciales, condiciones de compra, información sobre los productos y servicios, información posventa y demás que establece :company para el relacionamiento. Adicionalmente, estoy informado de mi obligación de actualizar anualmente la información que solicite la entidad o para la utilización de un producto o servicio.';

    private const FUNDS_ORIGIN = 'Declaro que mis ingresos y bienes provienen del desarrollo de mi actividad económica principal. Declaro que el origen de los recursos y demás activos proceden del giro ordinario de actividades lícitas.';

    private const VALUE_TRANSFER = 'Autorizo de manera previa, expresa e informada a :company para registrar, reportar y divulgar ante el Registro de Transferencias de Valor del Sector Salud (RTVSS), administrado por el Ministerio de Salud y Protección Social, la información relacionada con las transferencias de valor que eventualmente me sean realizadas, conforme a lo establecido en la Resolución 2881 de 2018 y las normas que la modifiquen o sustituyan.';

    private const CREDIT_BUREAU = 'Autorizo a :company para que consulte y reporte información a las centrales de riesgo y el uso de bases de consulta alternativas.';

    /**
     * Declaraciones del tipo de persona, por campo de CustomerVersion y en el orden del formato. Las cuatro primeras
     * son obligatorias (CustomerVersion::REQUIRED_DECLARATIONS); el RTVSS y las centrales de riesgo son autorizaciones.
     *
     * @return array<string, array{label: string, text: string}>
     */
    public static function for(PersonType $personType): array
    {
        $company = app(CompanySettings::class);
        $fill = fn (string $text): string => strtr($text, [
            ':company' => $company->legal_name,
            ':website' => (string) preg_replace('#^https?://#', '', (string) $company->website),
            ':address' => collect([$company->address, $company->city])->filter()->join(', '),
            ':email' => self::DATA_EMAIL,
        ]);

        $declarations = [
            'accepts_truthfulness' => ['label' => 'Declaración de veracidad', 'text' => $fill(self::TRUTHFULNESS)],
            'accepts_data_processing' => ['label' => 'Consentimiento para el tratamiento de datos personales', 'text' => $fill(self::DATA_PROCESSING)],
            'accepts_information_received' => ['label' => 'Declaración de información recibida', 'text' => $fill(self::INFORMATION_RECEIVED)],
            'accepts_funds_origin' => ['label' => 'Declaración de origen de fondos', 'text' => self::FUNDS_ORIGIN],
            'accepts_value_transfer' => ['label' => 'Autorización de reporte al RTVSS (Resolución 2881 de 2018)', 'text' => $fill(self::VALUE_TRANSFER)],
        ];

        if ($personType === PersonType::Legal) {
            $declarations['accepts_credit_bureau'] = ['label' => 'Autorización de consulta en centrales de riesgo', 'text' => $fill(self::CREDIT_BUREAU)];
        }

        return $declarations;
    }
}
