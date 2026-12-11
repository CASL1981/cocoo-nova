<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proveedores (formatos de vinculación y actualización: FO-300-01 persona natural V10 y
 * FO-300-37 persona jurídica V11, en doc/).
 *
 * El tercero es transversal y único por identificación; cada vinculación o actualización
 * es una versión histórica con la foto completa del formulario. Cada proceso
 * (Administrativo o Comercial) gestiona su propia vinculación con el tercero. Un proveedor
 * básico (por debajo del tope, hoy 2 SMMLV: CompanySettings::provider_form_wage_multiplier) no tiene
 * formato: sus datos mínimos van en providers. Solo Administrativo admite básicos.
 */
return new class extends Migration
{
    /**
     * Crea las ocho tablas de proveedores.
     *
     * - providers: tercero único por identification (sin DV). current_version_id, risk_level, is_pep y
     *   next_update_on resumen la versión vigente para filtrar el listado sin unir provider_versions; los
     *   actualiza ProviderWorkflow al aprobar. next_update_on = fecha de aprobación + 1 año
     *   (ej. aprobada el 2026-03-15 → vence el 2027-03-15). is_pep nace false.
     * - provider_versions: foto completa del formulario por vinculación o actualización. (provider_id,
     *   number) único: number es el consecutivo 1, 2, 3… dentro del proveedor. is_pep y risk_level los
     *   calcula SaveProviderVersion; los booleanos de declaraciones y de PEP nacen false (no aceptado / no
     *   aplica) y la persona debe marcarlos. Las columnas *_position copian el cargo del firmante.
     * - Llave circular providers.current_version_id → provider_versions: se agrega después de crear
     *   provider_versions (que apunta a providers); nullOnDelete deja al proveedor sin versión vigente.
     * - Hijas de la versión (contacts, shareholders, pep_relatives, documents, approvals) con
     *   cascadeOnDelete: no existen sin su versión. No llevan SoftDeletes ni Userstamps (excepción a la
     *   regla 5) porque la versión entera es el registro auditable.
     * - provider_version_contacts: (versión, role) único = un contacto por cada uno de los cinco roles fijos;
     *   job_title por defecto 'No informado' (ProviderVersionContact::DEFAULT_JOB_TITLE) para lo histórico.
     * - provider_version_shareholders.ownership_percentage decimal(5,2): admite 5.00 a 100.00, la regla
     *   del formato (participación ≥ 5 %, total ≤ 100 %).
     * - provider_linkages: (provider_id, scope) único = una sola vinculación por proceso. evaluation_criterion_id
     *   queda sin llave aquí porque su tabla vive en el módulo Administrativo, que agrega la restricción.
     * - provider_version_approvals: (versión, scope) único = una sola firma por proceso y versión.
     * - Ubicaciones con restrictOnDelete (no se borra físicamente una ubicación usada); CIIU y usuarios con
     *   nullOnDelete (el dato histórico de la versión se conserva sin la referencia).
     */
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table): void {
            $table->comment('Terceros proveedores, únicos por identificación y compartidos por los procesos que les compran.');
            $table->id()->comment('Identificador del proveedor.');
            $table->string('person_type', 20)->comment('Tipo de persona: natural o legal (jurídica).');
            $table->string('document_type', 5)->comment('Tipo de documento: RC, CC, TI, CE, PAS, NIT o UT.');
            $table->string('identification', 20)->unique()->comment('Número de identificación sin dígito de verificación.');
            $table->string('name', 255)->index()->comment('Razón social o nombres y apellidos según la versión vigente.');
            $table->string('email', 150)->nullable()->comment('Correo principal del proveedor (el del representante legal si no hay otro).');
            $table->string('phone', 50)->nullable()->comment('Teléfono o celular del proveedor.');
            $table->string('address', 255)->nullable()->comment('Dirección del domicilio o sede principal.');
            $table->foreignId('municipality_id')->nullable()->comment('Municipio del domicilio o sede principal (DIVIPOLA).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('contact_name', 150)->nullable()->comment('Persona de contacto del proveedor.');
            $table->unsignedBigInteger('current_version_id')->nullable()->comment('Versión aprobada vigente del formato de vinculación.');
            $table->string('risk_level', 10)->nullable()->comment('Nivel de riesgo de la versión vigente: high, medium o low.');
            $table->boolean('is_pep')->default(false)->comment('La versión vigente lo califica como persona expuesta políticamente (PEP).');
            $table->date('next_update_on')->nullable()->comment('Fecha límite de la actualización anual (aprobación + 1 año).');
            $table->auditColumns();
        });

        Schema::create('provider_versions', function (Blueprint $table): void {
            $table->comment('Versiones históricas del formato de vinculación (FO-300-01 natural, FO-300-37 jurídica): cada vinculación o actualización con la foto completa del formulario.');
            $table->id()->comment('Identificador de la versión.');
            $table->foreignId('provider_id')->comment('Proveedor al que pertenece la versión.')
                ->constrained('providers')->cascadeOnDelete();
            $table->unsignedSmallInteger('number')->comment('Consecutivo de la versión dentro del proveedor.');
            $table->string('request_type', 20)->comment('Tipo de solicitud: linkage (vinculación) o update (actualización).');
            $table->string('status', 20)->index()->comment('Estado: draft, verification, compliance, approval, approved o rejected.');

            // Identificación (foto del tercero en esta versión).
            $table->string('person_type', 20)->comment('Tipo de persona: natural o legal.');
            $table->string('document_type', 5)->comment('Tipo de documento del proveedor.');
            $table->string('identification', 20)->comment('Número de identificación sin dígito de verificación.');
            $table->string('name', 255)->comment('Razón social o nombres y apellidos.');
            $table->string('email', 150)->nullable()->comment('Correo electrónico del proveedor.');
            $table->string('phone', 50)->nullable()->comment('Teléfono o celular.');
            $table->string('address', 255)->nullable()->comment('Dirección de domicilio o de la sede principal.');
            $table->foreignId('department_id')->nullable()->comment('Departamento del domicilio o sede.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('municipality_id')->nullable()->comment('Municipio del domicilio o sede.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('country_id')->nullable()->comment('País de residencia (natural) o de constitución (jurídica).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('economic_activity_id')->nullable()->comment('Actividad económica principal (CIIU).')
                ->constrained('economic_activities')->nullOnDelete();
            $table->string('economic_activity_description', 255)->nullable()->comment('Descripción libre de la actividad económica.');

            // Persona natural.
            $table->date('document_issued_on')->nullable()->comment('Fecha de expedición del documento (natural).');
            $table->foreignId('nationality_country_id')->nullable()->comment('Nacionalidad, para CE o pasaporte (natural).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->date('birth_date')->nullable()->comment('Fecha de nacimiento (natural).');
            $table->foreignId('birth_department_id')->nullable()->comment('Departamento de nacimiento (natural).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('birth_municipality_id')->nullable()->comment('Municipio de nacimiento (natural).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('education_level', 100)->nullable()->comment('Nivel de educación, desde Características (natural).');
            $table->string('residence_zone', 10)->nullable()->comment('Zona del domicilio: urban o rural (natural).');
            $table->json('protection_groups')->nullable()
                ->comment('Grupos de protección especial constitucional (lista de textos de la característica provider_protection_group; natural).');
            $table->string('protection_group_other', 150)->nullable()->comment('Otro grupo de protección especial, si aplica (natural).');
            $table->string('occupation', 100)->nullable()->comment('Ocupación, desde Características (natural).');
            $table->string('occupation_other', 150)->nullable()->comment('Otra ocupación, si aplica (natural).');
            $table->string('employer_name', 255)->nullable()->comment('Empresa donde labora, si aplica (natural).');
            $table->string('employer_activity', 255)->nullable()->comment('Actividad económica de la empresa donde labora (natural).');
            $table->foreignId('employer_economic_activity_id')->nullable()->comment('CIIU de la empresa donde labora (natural).')
                ->constrained('economic_activities')->nullOnDelete();
            $table->string('minor_representative_name', 255)->nullable()->comment('Representante legal o apoderado de un menor de edad (natural).');
            $table->string('minor_representative_identification', 20)->nullable()->comment('Identificación del representante del menor de edad (natural).');
            $table->boolean('accepts_risk_bureau')->default(false)->comment('Autoriza la consulta y reporte en centrales de riesgo (natural).');

            // Persona jurídica.
            $table->string('tax_regime', 100)->nullable()->comment('Régimen tributario, desde Características (jurídica).');
            $table->string('company_type', 100)->nullable()->comment('Tipo de empresa (jurídica): texto de la opción de la característica provider_company_type.');
            $table->string('legal_representative_name', 255)->nullable()->comment('Nombre completo del representante legal (jurídica).');
            $table->string('legal_representative_document_type', 5)->nullable()->comment('Tipo de documento del representante legal (jurídica).');
            $table->string('legal_representative_identification', 20)->nullable()->comment('Identificación del representante legal (jurídica).');
            $table->decimal('total_assets', 18, 2)->nullable()->comment('Total de activos (jurídica).');
            $table->decimal('total_liabilities', 18, 2)->nullable()->comment('Total de pasivos (jurídica).');
            $table->decimal('total_equity', 18, 2)->nullable()->comment('Total de patrimonio (jurídica).');
            $table->boolean('in_insolvency')->default(false)->comment('Está en un proceso de ley de insolvencia (jurídica).');
            $table->decimal('other_activity_income', 18, 2)->nullable()->comment('Otros ingresos no operacionales o derivados de otra actividad (jurídica).');

            // Información financiera y moneda extranjera.
            $table->decimal('monthly_income', 18, 2)->nullable()->comment('Ingresos mensuales de la actividad principal.');
            $table->decimal('other_income', 18, 2)->nullable()->comment('Otros ingresos (natural) u otros ingresos no operacionales (jurídica).');
            $table->string('other_income_activity', 255)->nullable()->comment('Actividad de los otros ingresos (natural) o su concepto (jurídica).');
            $table->boolean('foreign_currency_operations')->default(false)->comment('Realiza operaciones en moneda extranjera.');
            $table->string('foreign_currency_detail', 255)->nullable()->comment('Operaciones o monedas extranjeras que maneja.');
            $table->boolean('has_foreign_accounts')->default(false)->comment('Posee cuentas en moneda extranjera.');
            $table->foreignId('foreign_account_country_id')->nullable()->comment('País de la cuenta en moneda extranjera.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('foreign_account_bank', 150)->nullable()->comment('Entidad financiera de la cuenta en moneda extranjera.');
            $table->string('foreign_account_type', 100)->nullable()->comment('Tipo de cuenta en moneda extranjera (ej. ahorros, corriente).');

            // Personas expuestas políticamente (PEP).
            $table->boolean('manages_public_resources')->default(false)->comment('Administra recursos públicos.');
            $table->boolean('declares_pep')->default(false)->comment('Se declara persona expuesta políticamente.');
            $table->string('public_office', 150)->nullable()->comment('Cargo público PEP.');
            $table->date('pep_starts_on')->nullable()->comment('Fecha de inicio en el cargo PEP.');
            $table->date('pep_ends_on')->nullable()->comment('Fecha de finalización del cargo PEP; vacía si sigue vigente.');
            $table->string('pep_type', 30)->nullable()->comment('Tipo de PEP (natural): national, foreign, international_organization o public_recognition.');
            $table->boolean('has_pep_relationship')->default(false)->comment('Tiene relación (familiar o de otro tipo) con un PEP.');
            // Persona PEP con quien tiene relación (jurídica). En natural va como fila del grupo familiar.
            $table->string('pep_relation_name', 255)->nullable()->comment('Nombre del PEP con quien tiene relación (jurídica).');
            $table->string('pep_relation_identification', 20)->nullable()->comment('Identificación del PEP con quien tiene relación (jurídica).');
            $table->string('pep_relation_office', 150)->nullable()->comment('Cargo del PEP con quien tiene relación (jurídica).');
            $table->date('pep_relation_starts_on')->nullable()->comment('Fecha de inicio en el cargo del PEP relacionado (jurídica).');
            $table->date('pep_relation_ends_on')->nullable()->comment('Fecha de finalización en el cargo del PEP relacionado; vacía si sigue vigente (jurídica).');
            $table->string('pep_relation_relationship', 100)->nullable()->comment('Relación con el PEP, desde Características provider_relationship (jurídica).');
            $table->boolean('is_pep')->default(false)->comment('Resultado calculado: el proveedor se considera PEP.');
            $table->string('risk_level', 10)->comment('Nivel de riesgo calculado: high, medium o low.');

            // Contactos y declaraciones.
            $table->text('dispatch_schedule')->nullable()->comment('Días y horarios de despacho de pedidos, si hay restricciones.');
            $table->boolean('accepts_truthfulness')->default(false)->comment('Declaración de veracidad de la información.');
            $table->boolean('accepts_data_processing')->default(false)->comment('Consentimiento para el tratamiento de datos personales (Ley 1581 de 2012).');
            $table->boolean('accepts_information_received')->default(false)->comment('Declaración de información recibida de COODESCOR.');
            $table->boolean('accepts_funds_origin')->default(false)->comment('Declaración de origen de fondos.');
            $table->boolean('accepts_electronic_means')->default(false)->comment('Acepta los mecanismos electrónicos de identificación y autenticación de la Ley 527 de 1999.');

            // Revisión y aprobación.
            $table->foreignId('submitted_by')->nullable()->comment('Usuario que envió la versión a verificación.')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->comment('Fecha de envío a verificación.');
            $table->string('submitted_position', 150)->nullable()->comment('Cargo de quien envió a verificación, al momento de firmar.');
            $table->foreignId('verified_by')->nullable()->comment('Responsable de la verificación de la información.')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->comment('Fecha de la verificación.');
            $table->string('verified_position', 150)->nullable()->comment('Cargo de quien verificó la información, al momento de firmar.');
            $table->text('verification_observations')->nullable()->comment('Datos relevantes de la verificación.');
            $table->date('restrictive_lists_checked_on')->nullable()
                ->comment('Fecha de consulta en listas restrictivas, obligatoria al verificar: representante legal y accionistas (jurídica) o la persona (natural).');
            $table->foreignId('compliance_by')->nullable()->comment('Oficial de cumplimiento que revisó al proveedor PEP.')->constrained('users')->nullOnDelete();
            $table->timestamp('compliance_at')->nullable()->comment('Fecha de la revisión del oficial de cumplimiento.');
            $table->string('compliance_position', 150)->nullable()->comment('Cargo del oficial de cumplimiento al momento de firmar u observar.');
            $table->text('compliance_observations')->nullable()->comment('Observaciones del oficial de cumplimiento.');
            $table->foreignId('rejected_by')->nullable()->comment('Usuario que rechazó la versión.')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->comment('Fecha del rechazo.');
            $table->text('rejection_reason')->nullable()->comment('Motivo del rechazo.');
            $table->timestamp('approved_at')->nullable()->comment('Fecha en que quedó aprobada por todos los procesos vinculados.');
            $table->foreignId('management_by')->nullable()
                ->comment('Usuario que aprobó como Gerencia (en el sistema) o registró la firma física de Gerencia.')
                ->constrained('users')->nullOnDelete();
            $table->string('management_position', 150)->nullable()->comment('Cargo de quien aprobó o registró la firma de Gerencia.');
            $table->boolean('management_in_system')->nullable()
                ->comment('true: Gerencia aprobó en el sistema; false: se registró su firma física; null: sin aprobación de Gerencia.');
            $table->date('management_signed_on')->nullable()->comment('Fecha de la aprobación de Gerencia (firma física o en el sistema).');
            $table->timestamp('management_registered_at')->nullable()->comment('Fecha en que se registró la aprobación de Gerencia.');
            $table->text('management_observations')->nullable()->comment('Observaciones de la aprobación de Gerencia.');

            $table->auditColumns();
            $table->unique(['provider_id', 'number']);
        });

        Schema::table('providers', function (Blueprint $table): void {
            $table->foreign('current_version_id')->references('id')->on('provider_versions')->nullOnDelete();
        });

        Schema::create('provider_version_contacts', function (Blueprint $table): void {
            $table->comment('Contactos del proveedor por cargo fijo del formato (parte inmutable de la versión).');
            $table->id()->comment('Identificador del contacto.');
            $table->foreignId('provider_version_id')->comment('Versión del formulario.')->constrained('provider_versions')->cascadeOnDelete();
            $table->string('role', 30)->comment('Cargo: sales_manager, sales_representative, billing, collections o technical_director.');
            $table->string('name', 150)->nullable()->comment('Nombre del funcionario.');
            $table->string('job_title', 100)->default('No informado')
                ->comment('Cargo del funcionario en la empresa del proveedor ("No informado" si el formato no lo trae).');
            $table->string('phone', 50)->nullable()->comment('Teléfono o celular.');
            $table->string('email', 150)->nullable()->comment('Correo electrónico.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
            $table->unique(['provider_version_id', 'role']);
        });

        Schema::create('provider_version_shareholders', function (Blueprint $table): void {
            $table->comment('Propietarios, consorciados o accionistas con participación de 5 % o más (persona jurídica).');
            $table->id()->comment('Identificador del accionista.');
            $table->foreignId('provider_version_id')->comment('Versión del formulario.')->constrained('provider_versions')->cascadeOnDelete();
            $table->string('document_type', 5)->comment('Tipo de documento del accionista.');
            $table->string('identification', 20)->comment('Número de identificación del accionista.');
            $table->string('name', 255)->comment('Nombre completo o razón social.');
            $table->string('legal_representative_name', 255)->nullable()->comment('Representante legal, si el accionista es persona jurídica.');
            $table->string('legal_representative_identification', 20)->nullable()->comment('Identificación del representante legal del accionista.');
            $table->decimal('ownership_percentage', 5, 2)->comment('Porcentaje de participación.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('provider_version_pep_relatives', function (Blueprint $table): void {
            $table->comment('Grupo básico familiar como PEP. En persona natural también la persona PEP con quien tiene relación (Es PEP, cargo y fin del cargo).');
            $table->id()->comment('Identificador del registro.');
            $table->foreignId('provider_version_id')->comment('Versión del formulario.')->constrained('provider_versions')->cascadeOnDelete();
            $table->string('document_type', 5)->nullable()->comment('Tipo de documento del familiar o relacionado.');
            $table->string('identification', 20)->nullable()->comment('Número de documento.');
            $table->string('name', 255)->comment('Nombres y apellidos.');
            $table->string('relationship', 100)->comment('Parentesco o relación, desde Características provider_relationship.');
            $table->boolean('is_pep')->default(false)->comment('La persona es PEP (columna "Es PEP" del formato natural).');
            $table->string('public_office', 150)->nullable()->comment('Cargo del PEP (formato natural).');
            $table->date('pep_ends_on')->nullable()->comment('Fecha de finalización en el cargo PEP; vacía si sigue vigente (formato natural).');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('provider_version_documents', function (Blueprint $table): void {
            $table->comment('Anexos de la versión (identificación, cámara de comercio, RUT, políticas de devolución, formulario firmado).');
            $table->id()->comment('Identificador del anexo.');
            $table->foreignId('provider_version_id')->comment('Versión del formulario.')->constrained('provider_versions')->cascadeOnDelete();
            $table->string('type', 150)->comment('Tipo de anexo: texto de la opción de la característica provider_document_type.');
            $table->string('path', 255)->comment('Ruta del archivo en el disco privado local.');
            $table->string('original_name', 255)->comment('Nombre original del archivo cargado.');
            $table->date('issued_on')->nullable()->comment('Fecha de expedición (obligatoria para la cámara de comercio).');
            $table->foreignId('uploaded_by')->nullable()->comment('Usuario que cargó el anexo.')->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->comment('Fecha de carga.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('provider_linkages', function (Blueprint $table): void {
            $table->comment('Vinculación de un proveedor con un proceso (administrativo o comercial); cada proceso la gestiona por separado.');
            $table->id()->comment('Identificador de la vinculación.');
            $table->foreignId('provider_id')->comment('Proveedor vinculado.')->constrained('providers')->cascadeOnDelete();
            $table->string('scope', 20)->comment('Tipo de proveedor: administrative o commercial.');
            $table->string('status', 20)->index()->comment('Estado: pending, active, inactive o rejected.');
            $table->string('commercial_segment', 100)->nullable()->comment('Segmento comercial (Fabricante, Distribuidor o Laboratorio, desde Características). Solo en la vinculación comercial, donde es obligatorio; vacío en la administrativa.');
            $table->string('payment_condition', 100)->nullable()->comment('Condición de pago negociada por el proceso, desde Características.');
            $table->string('payment_term', 100)->nullable()->comment('Plazo de pago negociado por el proceso, desde Características.');
            $table->unsignedBigInteger('evaluation_criterion_id')->nullable()->index()
                ->comment('Criterio de evaluación FO-400-37 (solo administrativa, obligatorio); FK en la migración del módulo Administrativo.');
            $table->timestamp('form_required_at')->nullable()
                ->comment('Fecha en que una orden de compra superó el tope (2 SMMLV) sin formato de vinculación vigente.');
            $table->string('form_required_reason', 255)->nullable()->comment('Orden o acumulado mensual que hizo exigible el formato de vinculación.');
            $table->foreignId('approved_by')->nullable()->comment('Usuario que aprobó la vinculación por primera vez.')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->comment('Fecha de la primera aprobación.');
            $table->foreignId('rejected_by')->nullable()->comment('Usuario que rechazó la vinculación.')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->comment('Fecha del rechazo de la vinculación.');
            $table->text('rejection_reason')->nullable()->comment('Motivo del rechazo de la vinculación.');
            $table->auditColumns();
            $table->unique(['provider_id', 'scope']);
        });

        Schema::create('provider_version_approvals', function (Blueprint $table): void {
            $table->comment('Firmas de aprobación de una versión por proceso (director o su reemplazo); Gerencia firma aparte en provider_versions.management_*.');
            $table->id()->comment('Identificador de la aprobación.');
            $table->foreignId('provider_version_id')->comment('Versión aprobada.')->constrained('provider_versions')->cascadeOnDelete();
            $table->string('scope', 20)->comment('Proceso cuya vinculación se aprueba: administrative o commercial.');
            $table->foreignId('user_id')->nullable()->comment('Usuario que aprobó (director del proceso o su reemplazo).')
                ->constrained('users')->nullOnDelete();
            $table->string('user_position', 150)->nullable()->comment('Cargo del director (o su reemplazo) al momento de aprobar.');
            $table->timestamp('approved_at')->comment('Fecha de la aprobación.');
            $table->text('observations')->nullable()->comment('Observaciones del aprobador.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
            $table->unique(['provider_version_id', 'scope']);
        });
    }

    /**
     * Elimina las tablas hijas primero, luego quita la llave circular current_version_id (sin eso no se
     * podría borrar provider_versions) y al final provider_versions y providers. Las tablas de módulos y
     * provider_legacy_updates, que apuntan a providers, deben revertirse antes.
     */
    public function down(): void
    {
        Schema::dropIfExists('provider_version_approvals');
        Schema::dropIfExists('provider_linkages');
        Schema::dropIfExists('provider_version_documents');
        Schema::dropIfExists('provider_version_pep_relatives');
        Schema::dropIfExists('provider_version_shareholders');
        Schema::dropIfExists('provider_version_contacts');

        Schema::table('providers', function (Blueprint $table): void {
            $table->dropForeign(['current_version_id']);
        });

        Schema::dropIfExists('provider_versions');
        Schema::dropIfExists('providers');
    }
};
