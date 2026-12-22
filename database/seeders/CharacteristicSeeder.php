<?php

namespace Database\Seeders;

use App\Enums\Status;
use App\Models\Characteristic;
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
 * Siembra el catálogo real de Characteristics de la organización.
 * Los nombres y códigos vienen directo del negocio; no se inventan aquí.
 *
 * Los códigos salen de las constantes de cada modelo (ej. Pending::EPS_CHARACTERISTIC_CODE): el código
 * es la llave con la que el sistema encuentra la lista, por eso no se escribe a mano. Lo llama
 * CharacteristicOptionSeeder antes de crear las opciones.
 */
class CharacteristicSeeder extends Seeder
{
    /**
     * Crea cada característica faltante como Activa. Idempotente por código: si ya existe no cambia
     * su nombre ni su estado (lo editado en pantalla se respeta).
     */
    public function run(): void
    {
        $characteristics = [
            StockOut::CLASSIFICATION_CHARACTERISTIC_CODE => 'Clasificación de agotados',
            Pending::CATEGORY_CHARACTERISTIC_CODE => 'Categoría de pendientes',
            Pending::EPS_CHARACTERISTIC_CODE => 'EPS',
            Pending::CONTRACTING_MODALITY_CHARACTERISTIC_CODE => 'Modalidad de contratación',
            Pending::INVOICING_METHOD_CHARACTERISTIC_CODE => 'Forma de facturación',
            // Proveedores (formato FO-300-01) y condiciones negociadas por cada proceso.
            ProviderVersion::OCCUPATION_CHARACTERISTIC_CODE => 'Ocupación (proveedores)',
            ProviderVersion::EDUCATION_LEVEL_CHARACTERISTIC_CODE => 'Nivel de educación (proveedores)',
            ProviderVersion::PROTECTION_GROUP_CHARACTERISTIC_CODE => 'Grupo de protección especial (proveedores)',
            ProviderVersion::RELATIONSHIP_CHARACTERISTIC_CODE => 'Parentesco o relación PEP',
            ProviderVersion::TAX_REGIME_CHARACTERISTIC_CODE => 'Régimen tributario',
            ProviderVersion::COMPANY_TYPE_CHARACTERISTIC_CODE => 'Tipo de empresa (proveedores)',
            ProviderVersionDocument::TYPE_CHARACTERISTIC_CODE => 'Tipo de anexo (proveedores)',
            ProviderLinkage::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE => 'Segmento comercial de proveedores',
            ProviderLinkage::PAYMENT_CONDITION_CHARACTERISTIC_CODE => 'Condición de pago',
            ProviderLinkage::PAYMENT_TERM_CHARACTERISTIC_CODE => 'Plazo de pago',
            // Administrativo: unidad de entrega con su contenido (ej. CAJA X 20). Opciones en AdministrativeArticleSeeder.
            Article::UNIT_CHARACTERISTIC_CODE => 'Unidad de artículos administrativos',
            // Administrativo: categorías de artículos; el empleado hace una requisición por categoría.
            Article::CATEGORY_CHARACTERISTIC_CODE => 'Categoría de artículos administrativos',
            // Tarifas de IVA vigentes (porcentaje como número): las usan las listas de precios y las órdenes de compra.
            VatRates::CHARACTERISTIC_CODE => 'Tarifas de IVA',
            // Administrativo: novedades de las prórrogas del plazo de revisión del director.
            ReviewExtension::REASON_CHARACTERISTIC_CODE => 'Novedades de prórroga de revisión',
            RequisitionItem::NOT_DELIVERED_REASON_CHARACTERISTIC_CODE => 'Motivos de no entrega de requisiciones',
            Delivery::RECEIPT_ISSUE_CHARACTERISTIC_CODE => 'Novedades del recibido de requisiciones',
            // Administrativo: "Seguimiento y control" de los criterios de evaluación de proveedores (FO-400-37).
            EvaluationCriterion::FOLLOW_UP_CHARACTERISTIC_CODE => 'Seguimiento y control de proveedores (FO-400-37)',
            // Ventas: espacio reservado del formato de clientes (FO-300-14 / FO-300-36) y sus anexos.
            Customer::PRICE_LIST_CHARACTERISTIC_CODE => 'Listado de precio de clientes',
            Customer::COMMERCIAL_SEGMENT_CHARACTERISTIC_CODE => 'Segmento comercial de clientes',
            CustomerDocument::TYPE_CHARACTERISTIC_CODE => 'Tipo de anexo (clientes)',
        ];

        foreach ($characteristics as $code => $name) {
            // Incluye las eliminadas: una característica eliminada en pantalla no se vuelve a crear.
            Characteristic::withTrashed()->firstOrCreate(['code' => $code], ['name' => $name, 'status' => Status::Active]);
        }
    }
}
