<?php

namespace Database\Seeders;

use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionDocument;
use App\Support\VatRates;
use Illuminate\Database\Seeder;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\EvaluationCriterion;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Models\ReviewExtension;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\StockOut;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerDocument;

/**
 * Siembra el catálogo de CharacteristicOptions de la organización.
 *
 * PROVISIONAL: las opciones de pendientes (categoría, EPS, modalidad y forma de
 * facturación) son valores iniciales para poder operar; deben reemplazarse por
 * el catálogo real del negocio, aquí o desde la pantalla de Características.
 *
 * Idempotente: crea solo las opciones que faltan (por característica + nombre exacto); nunca
 * cambia ni borra las editadas en pantalla. Un nombre repetido en la lista se crea una sola vez.
 * Una opción o característica eliminada en pantalla no se vuelve a crear (2026-12-10): la búsqueda incluye
 * las eliminadas, y las opciones de una característica eliminada no se siembran.
 * Las unidades de artículos administrativos no están aquí: las siembra AdministrativeArticleSeeder.
 */
class CharacteristicOptionSeeder extends Seeder
{
    /**
     * Opciones por código de característica (código => nombres en el orden en que se crean, que es
     * el orden por id en que las muestran los selects).
     */
    public const OPTIONS = [
        StockOut::CLASSIFICATION_CHARACTERISTIC_CODE => ['MEDICAMENTOS', 'MEDICAMENTOS DE CONTROL', 'ODONTOLOGIA', 'DISPOSITIVO'],
        Pending::CATEGORY_CHARACTERISTIC_CODE => ['PENDIENTE USUARIO', 'SOLICITADO POR GERENCIA', 'PENDIENTE USUARIO', 'PENDIENTE DE PEDIDO', 'AUMENTO DEMANDA',
            'SOLICITADO POR GERENCIA DE LA ESE', 'PEDIDO DE ODONTOLOGIA', 'KIT PROFILAXIS MENOR', 'AUMENTO DE DEMANDA',
            'PARA STOCK DE URGENCIAS', 'SOLICITADO POR ALMACEN', 'REPOSICION KIT DE VIOLENCIO SEXUAL', 'PEDIDO DE ODONTOLOGIA',
            'PEDIDO ESTERILIZACION', 'PEDIDO LABORATORIO CLINICO', 'PEDIDO ODONTOLOGIA', 'SOLICITADO POR GERENCIA PARA LABORATORIO',
            'PARA KIT VIOLENCIA SEXUAL', 'PARA CARRO DE PARO'],
        Pending::EPS_CHARACTERISTIC_CODE => ['NUEVA EPS', 'COOSALUD', 'MUTUAL SER', 'SALUD TOTAL', 'SANITAS'],
        Pending::CONTRACTING_MODALITY_CHARACTERISTIC_CODE => ['CAPITADO', 'EVENTO', 'PGP'],
        Pending::INVOICING_METHOD_CHARACTERISTIC_CODE => ['CAPITADO', 'EVENTO'],
        // Listas de la hoja "Criterios" de los formatos FO-300-01 V10 y FO-300-37 V11 (valores reales del formato).
        ProviderVersion::OCCUPATION_CHARACTERISTIC_CODE => ['Empleado', 'Independiente', 'Pensionado', 'Estudiante', 'Otro'],
        ProviderVersion::EDUCATION_LEVEL_CHARACTERISTIC_CODE => ['Primaria', 'Secundaria', 'Técnico o tecnólogo', 'Universitario (pregrado)',
            'Posgrado (especialización, maestría, doctorado)'],
        ProviderVersion::PROTECTION_GROUP_CHARACTERISTIC_CODE => ['Niños, niñas y adolescentes', 'Mujer cabeza de familia', 'Pueblos indígenas',
            'Mayores de 60 años', 'Víctima del conflicto armado', 'Población afrocolombiana', 'Población diversa/LGBTIQ', 'Persona con discapacidad física, mental o sensorial',
            'Persona en condición de pobreza extrema', 'Otro', 'No aplica'],
        ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE => ['Padre/Madre', 'Suegro(a)', 'Hijo(a)', 'Yerno(a)', 'Abuelo(a)', 'Hermano(a)',
            'Cuñado(a)', 'Nieto(a)', 'Esposo(a)'],
        // PROVISIONAL: régimen, segmento y condiciones de pago se ajustan desde la pantalla de Características.
        ProviderVersion::TAX_REGIME_CHARACTERISTIC_CODE => ['Responsable de IVA', 'No responsable de IVA', 'Régimen simple de tributación',
            'Gran contribuyente', 'Régimen tributario especial'],
        ProviderVersion::COMPANY_TYPE_CHARACTERISTIC_CODE => ['Pública', 'Privada', 'Mixta', 'Unión temporal'],
        // Anexos del FO-300-01; la cámara de comercio y el RUT conservan su nombre (vigencia de 3 meses y 30 días).
        ProviderVersionDocument::TYPE_CHARACTERISTIC_CODE => ['Documento de identificación', ProviderVersionDocument::CHAMBER_OF_COMMERCE_TYPE,
            'Registro único tributario (RUT)', 'Políticas de devolución', 'Formulario FO-300-01 firmado', 'Otro'],
        // "Segmento comercial" del FO-300-37 (decisión del 2026-12-09): obligatorio en la vinculación comercial.
        ProviderLinkage::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE => ['Fabricante', 'Distribuidor', 'Laboratorio'],
        ProviderLinkage::PAYMENT_CONDITION_CHARACTERISTIC_CODE => ['Contado', 'Crédito'],
        // 120 días: plazo de varios laboratorios de la base de proveedores comerciales (2026-12-17).
        ProviderLinkage::PAYMENT_TERM_CHARACTERISTIC_CODE => ['Contado', '30 días', '45 días', '60 días', '90 días', '120 días'],
        // Tarifas de IVA vigentes en Colombia (Estatuto Tributario): exento/excluido 0 %, 5 % y general 19 %.
        VatRates::CHARACTERISTIC_CODE => ['0', '5', '19'],
        // Categorías de artículos administrativos (una requisición por categoría); se agregan otras desde la pantalla.
        Article::CATEGORY_CHARACTERISTIC_CODE => ['Papelería', 'Aseo', 'Cafetería'],
        // Novedades del director que justifican una prórroga o la aprobación por vencimiento (especificación, fase 5).
        ReviewExtension::REASON_CHARACTERISTIC_CODE => ['Incapacidad', 'Permiso', 'Vacaciones', 'Reuniones', 'Otro'],
        RequisitionItem::NOT_DELIVERED_REASON_CHARACTERISTIC_CODE => ['Sin existencias', 'Artículo descontinuado', 'Cancelado por el solicitante', 'Otro'],
        Delivery::RECEIPT_ISSUE_CHARACTERISTIC_CODE => ['Cantidad diferente', 'Artículo dañado', 'Artículo equivocado', 'Otro'],
        // "Seguimiento y control" del FO-400-37 v4 (Criterios de evaluación de proveedores), con la redacción depurada.
        EvaluationCriterion::FOLLOW_UP_CHARACTERISTIC_CODE => [
            'Evaluación inicial y reevaluación',
            'Evaluación inicial y reevaluación o seguimiento a las órdenes de compra o prestación de servicio, según aplique',
            'Seguimiento a la prestación del servicio, si aplica',
            'Seguimiento a la prestación del servicio o reclamos, si aplica',
            'Seguimiento a la prestación del servicio según factura',
            'Seguimiento al contrato o a la prestación del servicio, si aplica',
            'Seguimiento a contratos u órdenes de prestación de servicio, si aplica',
            'Seguimiento a las órdenes de compra o prestación de servicio, si aplica',
            'Seguimiento de la planilla de envíos de pedidos',
            'ANEXO 2. Encuesta de satisfacción de servicios prestados, FO-300-01, datos generales del proveedor',
            'ANEXO 3. Encuesta de satisfacción de servicios prestados, FO-400-35 servicio de transporte',
            'Encuesta de satisfacción en FO-400-61 "Evaluación de capacitaciones y entrenamiento"',
        ],
        // Ventas (2026-12-22): anexos de los formatos FO-300-14 / FO-300-36; la cámara de comercio conserva su nombre (vigencia de 3 meses).
        CustomerDocument::TYPE_CHARACTERISTIC_CODE => ['Documento de identificación', CustomerDocument::CHAMBER_OF_COMMERCE_TYPE,
            'Registro único tributario (RUT)', 'Acuerdo de creación de la entidad', 'Formato de vinculación firmado', 'Otro'],
        // PROVISIONAL: listados de precio iniciales para poder operar; se ajustan en Características.
        Customer::PRICE_LIST_CHARACTERISTIC_CODE => ['Lista general', 'Lista asociados', 'Lista institucional'],
        // Segmento comercial = servicio que presta el cliente (columna "servicio prestado" de la base de clientes, 2026-12-22).
        Customer::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE => Customer::SEGMENTS,
    ];

    /**
     * Crea primero las características (CharacteristicSeeder) y luego sus opciones Activas.
     * Falla (firstOrFail) si un código de OPTIONS no existe en CharacteristicSeeder: ambas listas
     * deben mantenerse a la par.
     */
    public function run(): void
    {
        $this->call([CharacteristicSeeder::class]);

        foreach (self::OPTIONS as $code => $names) {
            $characteristic = Characteristic::withTrashed()->where('code', $code)->firstOrFail();

            if ($characteristic->trashed()) {
                continue;
            }

            foreach ($names as $name) {
                CharacteristicOption::withTrashed()->firstOrCreate(
                    ['characteristic_id' => $characteristic->id, 'name' => $name],
                    ['status' => Status::Active]
                );
            }
        }
    }
}
