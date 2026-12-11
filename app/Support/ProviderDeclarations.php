<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\PersonType;
use App\Settings\CompanySettings;

/**
 * Textos de la sección "Declaraciones y autorizaciones" de los formatos físicos vigentes
 * (doc/FO-300-01 ... NATURAL V10 y doc/FO-300-37 ... JURÍDICA V11). Se muestran completos al pasar
 * el mouse por el ícono de cada declaración (formulario y detalle) y en el PDF.
 *
 * Diferencias por tipo de persona: el correo de tratamiento de datos del formato natural es
 * contratacion@ y el del jurídico thcalidad@; centrales de riesgo solo está en el natural; los
 * mecanismos electrónicos están en ambos, con distinta redacción.
 */
final class ProviderDeclarations
{
    // Textos corregidos para formulario y detalle. ":email" se reemplaza por el correo del tipo de persona y
    // ":company", ":website" y ":address" por los Datos de la empresa (2026-12-10: antes el nombre estaba fijo).
    private const TRUTHFULNESS = 'Certifico que toda la información suministrada en este formato es verídica y autorizo a :company para que la verifique ante cualquier persona natural o jurídica, pública o privada, sin limitación alguna; y declaro que estoy informado de mi obligación de actualizar o confirmar la información suministrada una vez al año o cuando lo amerite.';

    private const DATA_PROCESSING = 'De acuerdo con la Ley Estatutaria 1581 de 2012 sobre protección de datos personales y normas que la reglamenten, autorizo, como titular de los datos, que éstos sean incorporados en una base de datos responsabilidad de :company, siendo tratados con la finalidad de mantener, desarrollar y controlar la presente relación contractual y con base a la política de tratamiento de datos personales, a la cual podré tener acceso en la página web :website o a través del correo electrónico :email. Asimismo, declaro haber sido informado de que puedo ejercitar los derechos de acceso, corrección, supresión, revocación o reclamo por infracción sobre mis datos, mediante escrito dirigido a :company a la dirección de correo electrónico :email indicando en el asunto el derecho que desea ejercitar, o mediante correo ordinario remitido a la dirección :address.';

    private const INFORMATION_RECEIVED = 'Declaro que he recibido la información sobre las políticas comerciales, sobre los requisitos de selección, contratación, seguimiento, evaluación y calidad de :company. Manifiesto conocer los procedimientos de operación y facturación. Adicionalmente, estoy enterado de mi obligación de actualizar anualmente la información que solicite la entidad y dar cumplimiento a los estándares exigidos para mantener el vínculo comercial.';

    private const FUNDS_ORIGIN = 'Declaro que mis ingresos y bienes provienen del desarrollo de mi actividad económica principal. Declaro que el origen de los recursos y demás activos proceden del giro ordinario de actividades lícitas.';

    private const RISK_BUREAU = 'Autorizo a la cooperativa para que consulte y reporte información a las centrales de riesgo y el uso de bases de consulta alternativas.';

    private const ELECTRONIC_MEANS_NATURAL = 'La organización podrá usar los mecanismos electrónicos alternativos que garanticen la verificación y autenticación de la identidad de acuerdo con lo señalado en la Ley 527 de 1999.';

    private const ELECTRONIC_MEANS_LEGAL = 'Autorización expresa para el uso de mecanismos electrónicos de identificación y autenticación conforme a la Ley 527 de 1999.';

    // Redacción literal del formato natural V10 (con sus errores), solo para el PDF.
    private const PDF_ELECTRONIC_MEANS_NATURAL = 'La organización podrá usar los mecanismos electronicos alternativos que garanticen la verificación y autenticación de la identidad de acuerdo a lo señalado en la Ley 527 de 999.';

    private const PDF_RISK_BUREAU = 'Autorizo a la cooperativa para que consulte y reporte informacion a las centrales de riesgo y el uso de bases de consulta alternativas.';

    /**
     * Declaraciones que aplican al tipo de persona, por campo de ProviderVersion y en el orden del formato.
     *
     * Siempre: veracidad, tratamiento de datos (con el correo según el tipo, reemplazando ":email"),
     * información recibida y origen de fondos. Natural agrega mecanismos electrónicos y centrales de
     * riesgo; jurídica solo mecanismos electrónicos (con su propia redacción).
     *
     * @return array<string, array{label: string, text: string}> Campo booleano de ProviderVersion => etiqueta corta y texto completo.
     */
    public static function for(PersonType $personType): array
    {
        $natural = $personType === PersonType::Natural;
        $email = $natural ? 'contratacion@coodescor.org.co' : 'thcalidad@coodescor.org.co';
        $company = app(CompanySettings::class);
        $fill = fn (string $text): string => strtr($text, [
            ':company' => $company->legal_name,
            ':website' => (string) preg_replace('#^https?://#', '', (string) $company->website),
            ':address' => collect([$company->address, $company->city])->filter()->join(', '),
            ':email' => $email,
        ]);

        $declarations = [
            'accepts_truthfulness' => ['label' => 'Declaración de veracidad', 'text' => $fill(self::TRUTHFULNESS)],
            'accepts_data_processing' => ['label' => 'Consentimiento para el tratamiento de datos personales', 'text' => $fill(self::DATA_PROCESSING)],
            'accepts_information_received' => ['label' => 'Declaración de información recibida por '.$company->legal_name, 'text' => $fill(self::INFORMATION_RECEIVED)],
            'accepts_funds_origin' => ['label' => 'Declaración de origen de fondos', 'text' => self::FUNDS_ORIGIN],
        ];

        if ($natural) {
            $declarations['accepts_electronic_means'] = ['label' => 'Acepta mecanismos electrónicos de verificación (Ley 527 de 1999)', 'text' => self::ELECTRONIC_MEANS_NATURAL];
            $declarations['accepts_risk_bureau'] = ['label' => 'Autoriza la consulta y reporte en centrales de riesgo', 'text' => self::RISK_BUREAU];
        } else {
            $declarations['accepts_electronic_means'] = ['label' => 'Declaración de uso de mecanismos electrónicos', 'text' => self::ELECTRONIC_MEANS_LEGAL];
        }

        return $declarations;
    }

    /**
     * Declaraciones para el PDF, con la redacción literal del formato físico. 'label' null = casilla
     * con el texto en la misma línea (así aparecen las dos últimas del formato natural).
     *
     * Parte de for() y solo reemplaza las declaraciones cuya redacción impresa difiere: en natural,
     * mecanismos electrónicos y centrales de riesgo (sin etiqueta, texto literal con sus errores);
     * en jurídica, la etiqueta de mecanismos electrónicos tal como está escrita en el formato.
     *
     * @return array<string, array{label: string|null, text: string}>
     */
    public static function forPdf(PersonType $personType): array
    {
        $declarations = self::for($personType);

        if ($personType === PersonType::Natural) {
            $declarations['accepts_electronic_means'] = ['label' => null, 'text' => self::PDF_ELECTRONIC_MEANS_NATURAL];
            $declarations['accepts_risk_bureau'] = ['label' => null, 'text' => self::PDF_RISK_BUREAU];
        } else {
            $declarations['accepts_electronic_means'] = ['label' => 'Declaración de uso de mecanismos eléctronicos', 'text' => self::ELECTRONIC_MEANS_LEGAL];
        }

        return $declarations;
    }
}
