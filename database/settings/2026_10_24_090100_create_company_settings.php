<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Valores iniciales de los datos de la empresa (grupo "company" de spatie/laravel-settings, CompanySettings); se
 * completan y cambian desde Configuración → Datos de la empresa (los festivos y el sábado, desde Festivos).
 * Etapa de desarrollo: toda clave nueva del grupo se agrega aquí, no en migraciones add_* (decisión del 2026-12-18).
 */
return new class extends SettingsMigration
{
    /**
     * Crea las propiedades del grupo company con su valor inicial.
     */
    public function up(): void
    {
        // Datos de la empresa. legal_name 'COODESCOR' y nit '812001561' (sin dígito de verificación) encabezan los
        // PDF y no pueden quedar vacíos (string no nulos). Contacto en null: lo llena CompanySettingsSeeder o la
        // pantalla. logo_path en null: el logo se carga en Datos de la empresa y se embebe en los PDF.
        $this->migrator->add('company.legal_name', 'COODESCOR');
        $this->migrator->add('company.nit', '812001561');
        $this->migrator->add('company.address', null);
        $this->migrator->add('company.city', null);
        $this->migrator->add('company.phone', null);
        $this->migrator->add('company.email', null);
        $this->migrator->add('company.website', null);
        $this->migrator->add('company.logo_path', null);

        // Representante legal (2026-12-18): firma como EMPLEADOR los contratos de trabajo de Talento Humano. En null: los
        // fija CompanySettingsSeeder o la pantalla. El cargo con que firma, 'Gerente' por defecto.
        $this->migrator->add('company.legal_representative_name', null);
        $this->migrator->add('company.legal_representative_identification', null);
        $this->migrator->add('company.legal_representative_expedition_place', null);
        $this->migrator->add('company.legal_representative_title', 'Gerente');

        // Oficial de cumplimiento principal y suplente (ids de users; mismas facultades): dan el visto bueno a los
        // proveedores PEP. En null porque aún no hay usuarios al migrar: los fija CompanySettingsSeeder. Con ambos en
        // null CompanySettings::complianceOfficerIds() devuelve [] y nadie da el visto bueno de cumplimiento.
        $this->migrator->add('company.compliance_officer_id', null);
        $this->migrator->add('company.compliance_alternate_officer_id', null);

        // SMMLV por año (pesos enteros; los años siguientes se agregan en la pantalla) y múltiplo que hace exigible el
        // FO-300-01. Tope = SMMLV × múltiplo: 1.750.905 × 2 = $3.501.810; una orden (o el acumulado mensual del
        // proceso, con IVA) por encima exige el formato (ProviderPurchaseRules). Un año sin valor → minimumWage() null.
        $this->migrator->add('company.minimum_wages', ['2026' => 1750905]);
        $this->migrator->add('company.provider_form_wage_multiplier', 2);

        // Revisión del FO-300-01. Gerencia aprueba a los PEP en físico ('physical': registro informativo que no
        // bloquea; un valor desconocido se trata igual) o en el sistema ('system': "Aprobar como Gerencia" obligatorio).
        // Cargos verificadores por alcance: listas vacías = verifica cualquiera con el permiso process (valores
        // iniciales en ProviderVerifierSeeder).
        $this->migrator->add('company.provider_pep_management_approval', 'physical');
        $this->migrator->add('company.provider_verifier_positions', ['administrative' => [], 'commercial' => []]);

        // Enlace del proveedor (2026-12-18): true = también se envía a proveedores sin FO-300-01 aprobado para que
        // diligencien su primer formato (vinculación); false = solo para actualizar un formato aprobado.
        $this->migrator->add('company.provider_invitation_without_approved_form', true);

        // Revisión del formato de clientes FO-300-14 / FO-300-36 (2026-12-22): mismo interruptor de Gerencia que en
        // proveedores, pero aquí Gerencia es quien APRUEBA a los PEP y, por el Consejo, a los asociados. 'physical' =
        // se registra la firma en papel (con el acta en los asociados) y con ese registro el formato queda aprobado;
        // 'system' = Gerencia aprueba con su contraseña. Cargos verificadores: vacío = cualquiera con customers-process
        // (valores iniciales en CustomerVerifierSeeder: Auxiliar y Coordinador de Compras).
        $this->migrator->add('company.customer_pep_management_approval', 'physical');
        $this->migrator->add('company.customer_verifier_positions', []);
        // Cargos de los vendedores (2026-12-22): solo los usuarios activos con estos cargos se eligen como vendedor de un
        // cliente; vacío = cualquier usuario activo (valores iniciales en CustomerSellerSeeder: Representante y Auxiliar de Ventas).
        $this->migrator->add('company.customer_seller_positions', []);
        // Enlace del cliente (fase 3, 2026-12-22): true = también se envía a clientes sin un formato aprobado (los de la
        // carga inicial sin formato digital diligencian su primer formato); false = solo para la actualización anual.
        $this->migrator->add('company.customer_invitation_without_approved_form', true);

        // Calendario laboral: el sábado no es hábil (App\Support\BusinessDays). Se cambia en Festivos.
        // Ej.: con false, 2 hábiles después del viernes 20/11/2026 = martes 24/11/2026; con true = lunes 23/11/2026.
        $this->migrator->add('company.saturday_is_business_day', false);

        // Órdenes de compra (FO-400-28, 2026-11-20): sitio de entrega en null = dirección y ciudad de la empresa
        // (CompanySettings::purchaseDeliveryPlace()); tiempo de entrega en texto libre que se copia a cada orden.
        $this->migrator->add('company.purchase_delivery_place', null);
        $this->migrator->add('company.purchase_delivery_time', '5 días hábiles');
    }
};
