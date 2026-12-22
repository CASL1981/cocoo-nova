<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes (módulo Ventas) y su formato de vinculación y actualización: FO-300-14 (persona natural) y
 * FO-300-36 (persona jurídica). Igual que los proveedores, el cliente guarda el resumen de la versión
 * vigente y cada vinculación o actualización anual es una versión con la foto completa del formulario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_customers', function (Blueprint $table): void {
            $table->comment('Clientes de la empresa: datos básicos, espacio reservado de la empresa del formato y resumen de la versión vigente.');
            $table->id()->comment('Identificador del cliente.');
            $table->string('person_type', 20)->comment('Tipo de persona: natural o legal.');
            $table->string('document_type', 5)->comment('Tipo de documento del cliente.');
            $table->string('identification', 20)->unique()->comment('Número de identificación sin dígito de verificación (único).');
            $table->string('name', 255)->comment('Razón social o nombres y apellidos.');
            $table->string('email', 150)->nullable()->comment('Correo electrónico del cliente.');
            $table->string('phone', 50)->nullable()->comment('Teléfono o celular.');
            $table->string('address', 255)->nullable()->comment('Dirección de domicilio.');
            $table->foreignId('municipality_id')->nullable()->comment('Municipio del domicilio.')
                ->constrained('geographic_locations')->restrictOnDelete();

            // Espacio reservado para uso exclusivo de la empresa (no lo diligencia el cliente).
            $table->boolean('is_associate')->default(false)->comment('Es asociado de la cooperativa: siempre PEP y lo aprueba el Consejo de Administración.');
            $table->string('linked_by', 20)->comment('Cliente vinculado por: company (la empresa) o seller (vendedor).');
            $table->string('linker_name', 150)->nullable()->comment('Nombre de la persona que vincula: copia del nombre del vendedor (seller_id) o el funcionario de la empresa; en la carga inicial, el nombre del sistema anterior.');
            $table->foreignId('seller_id')->nullable()->comment('Usuario vendedor que vincula al cliente: recibe el aviso cuando el cliente firma por el enlace (sin vendedor, los administradores).')
                ->constrained('users')->nullOnDelete();
            $table->string('price_list', 100)->nullable()->comment('Listado de precio: texto de la característica customer_price_list (vacío en los clientes de la carga inicial hasta diligenciarlo).');
            $table->string('channel', 20)->nullable()->comment('Canal: institutional o commercial (vacío en los clientes de la carga inicial hasta diligenciarlo).');
            $table->string('commercial_segment', 100)->nullable()->comment('Segmento comercial: texto de la característica customer_commercial_segment (servicio que presta el cliente).');
            $table->date('linked_on')->nullable()->comment('Fecha de vinculación del cliente (la del sistema anterior en la carga inicial).');
            $table->string('status', 20)->index()->comment('Estado: pending, active, inactive o rejected.');

            // Resumen de la versión vigente (o del Borrador mientras nunca se haya aprobado).
            $table->unsignedBigInteger('current_version_id')->nullable()->comment('Versión aprobada vigente del formato.');
            $table->string('risk_level', 10)->nullable()->comment('Nivel de riesgo: high, medium o low.');
            $table->boolean('is_pep')->default(false)->comment('Se considera persona expuesta políticamente (PEP); todo asociado lo es.');
            $table->date('next_update_on')->nullable()->comment('Fecha límite de la actualización anual (aprobación + 1 año).');
            $table->auditColumns();
        });

        Schema::create('sales_customer_versions', function (Blueprint $table): void {
            $table->comment('Versiones del formato de clientes (FO-300-14 natural, FO-300-36 jurídica): cada vinculación o actualización con la foto completa del formulario.');
            $table->id()->comment('Identificador de la versión.');
            $table->foreignId('customer_id')->comment('Cliente al que pertenece la versión.')
                ->constrained('sales_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('number')->comment('Consecutivo de la versión dentro del cliente.');
            $table->string('request_type', 20)->comment('Tipo de solicitud: linkage (vinculación) o update (actualización de datos).');
            $table->string('status', 20)->index()->comment('Estado: draft, verification, compliance, approval, approved o rejected.');

            // 1. Información del cliente.
            $table->string('person_type', 20)->comment('Tipo de persona: natural o legal.');
            $table->string('document_type', 5)->comment('Tipo de documento del cliente.');
            $table->string('identification', 20)->comment('Número de identificación sin dígito de verificación.');
            $table->string('name', 255)->comment('Razón social o nombres y apellidos.');
            $table->string('email', 150)->nullable()->comment('Correo electrónico.');
            $table->string('phone', 50)->nullable()->comment('Teléfono o celular.');
            $table->string('address', 255)->nullable()->comment('Dirección de domicilio.');
            $table->foreignId('department_id')->nullable()->comment('Departamento de domicilio.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('municipality_id')->nullable()->comment('Municipio de domicilio.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('country_id')->nullable()->comment('País de residencia (natural) o de constitución (jurídica).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->foreignId('economic_activity_id')->nullable()->comment('Actividad económica (CIIU): obligatoria en jurídica, "si aplica" en natural.')
                ->constrained('economic_activities')->nullOnDelete();
            $table->string('economic_activity_description', 255)->nullable()->comment('Descripción del CIIU elegido (la fija el sistema).');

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
            $table->json('protection_groups')->nullable()->comment('Grupos de protección especial constitucional (textos de Características; natural).');
            $table->string('protection_group_other', 150)->nullable()->comment('Otro grupo de protección especial, si aplica (natural).');
            $table->string('occupation', 100)->nullable()->comment('Ocupación, desde Características (natural).');
            $table->string('occupation_other', 150)->nullable()->comment('Otra ocupación, si aplica (natural).');
            $table->string('employer_name', 255)->nullable()->comment('Empresa donde labora, si aplica (natural).');
            $table->string('independent_activity', 255)->nullable()->comment('Actividad económica para independientes (natural).');
            $table->string('minor_representative_name', 255)->nullable()->comment('Representante legal o apoderado de un menor de edad (natural).');
            $table->string('minor_representative_identification', 20)->nullable()->comment('Identificación del representante del menor de edad (natural).');

            // Persona jurídica.
            $table->string('tax_regime', 100)->nullable()->comment('Régimen tributario, desde Características (jurídica).');
            $table->string('company_type', 100)->nullable()->comment('Tipo de empresa (pública, privada, mixta, unión temporal), desde Características (jurídica).');
            $table->string('legal_representative_name', 255)->nullable()->comment('Nombre completo del representante legal (jurídica).');
            $table->string('legal_representative_document_type', 5)->nullable()->comment('Tipo de documento del representante legal (jurídica).');
            $table->string('legal_representative_identification', 20)->nullable()->comment('Identificación del representante legal (jurídica).');
            $table->decimal('total_assets', 18, 2)->nullable()->comment('Total de activos (jurídica).');
            $table->decimal('total_liabilities', 18, 2)->nullable()->comment('Total de pasivos (jurídica).');
            $table->decimal('total_equity', 18, 2)->nullable()->comment('Total de patrimonio (jurídica).');

            // 2. Información financiera y moneda extranjera.
            $table->decimal('monthly_income', 18, 2)->nullable()->comment('Ingresos mensuales derivados de la actividad principal.');
            $table->decimal('other_income', 18, 2)->nullable()->comment('Otros ingresos (natural) u otros ingresos no operacionales o derivados de otra actividad (jurídica).');
            $table->string('other_income_activity', 255)->nullable()->comment('Actividad de la que provienen los otros ingresos (natural).');
            $table->boolean('in_insolvency')->default(false)->comment('Está en un proceso de ley de insolvencia.');
            $table->boolean('foreign_currency_operations')->default(false)->comment('Realiza operaciones en moneda extranjera.');
            $table->string('foreign_currency_detail', 255)->nullable()->comment('Operaciones en moneda extranjera que realiza.');
            $table->boolean('has_foreign_accounts')->default(false)->comment('Posee cuentas en moneda extranjera.');
            $table->foreignId('foreign_account_country_id')->nullable()->comment('País de la cuenta en moneda extranjera.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('foreign_account_bank', 150)->nullable()->comment('Entidad financiera de la cuenta en moneda extranjera.');
            $table->string('foreign_account_type', 100)->nullable()->comment('Tipo de cuenta en moneda extranjera (ej. ahorros, corriente).');

            // 3. Personas expuestas políticamente (PEP).
            $table->boolean('manages_public_resources')->default(false)->comment('Administra recursos públicos.');
            $table->boolean('declares_pep')->default(false)->comment('Se declara persona expuesta políticamente.');
            $table->string('public_office', 150)->nullable()->comment('Cargo público PEP.');
            $table->date('pep_starts_on')->nullable()->comment('Fecha de inicio en el cargo PEP.');
            $table->date('pep_ends_on')->nullable()->comment('Fecha de finalización del cargo PEP; vacía si sigue vigente.');
            $table->boolean('has_pep_relationship')->default(false)->comment('Tiene relación (familiar o de asociación) con un PEP.');
            $table->boolean('is_pep')->default(false)->comment('Resultado calculado: el cliente se considera PEP (todo asociado lo es).');
            $table->string('risk_level', 10)->comment('Nivel de riesgo calculado: high, medium o low.');

            // 4. Pedidos y 5. declaraciones.
            $table->text('orders_reception_schedule')->nullable()->comment('Recepción de pedidos: días y horarios si hay restricciones.');
            $table->boolean('accepts_truthfulness')->default(false)->comment('Certifica la veracidad de la información.');
            $table->boolean('accepts_data_processing')->default(false)->comment('Autoriza el tratamiento de datos personales (Ley 1581 de 2012).');
            $table->boolean('accepts_information_received')->default(false)->comment('Declara haber recibido las políticas comerciales y de posventa.');
            $table->boolean('accepts_funds_origin')->default(false)->comment('Declara el origen lícito de sus ingresos y bienes.');
            $table->boolean('accepts_value_transfer')->default(false)->comment('Autoriza el reporte al Registro de Transferencias de Valor del Sector Salud (Resolución 2881 de 2018).');
            $table->boolean('accepts_credit_bureau')->default(false)->comment('Autoriza consultar y reportar a centrales de riesgo (jurídica).');

            // Verificación de la información / aprobación de la vinculación (espacio de firmas del formato).
            $table->foreignId('submitted_by')->nullable()->comment('Usuario que envió el formato a verificación.')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->comment('Fecha de envío a verificación.');
            $table->string('submitted_position', 150)->nullable()->comment('Cargo de quien envió a verificación, al momento de firmar.');
            $table->foreignId('verified_by')->nullable()->comment('Responsable de la verificación de la información.')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->comment('Fecha de la verificación.');
            $table->string('verified_position', 150)->nullable()->comment('Cargo de quien verificó, al momento de firmar.');
            $table->text('verification_observations')->nullable()->comment('Observaciones de la verificación.');
            $table->date('restrictive_lists_checked_on')->nullable()->comment('Fecha de consulta en listas restrictivas (persona natural, o representante legal y accionistas).');
            $table->foreignId('compliance_by')->nullable()->comment('Oficial de cumplimiento que verificó al cliente PEP o asociado.')->constrained('users')->nullOnDelete();
            $table->timestamp('compliance_at')->nullable()->comment('Fecha de la verificación del oficial de cumplimiento.');
            $table->string('compliance_position', 150)->nullable()->comment('Cargo del oficial de cumplimiento al momento de firmar.');
            $table->text('compliance_observations')->nullable()->comment('Observaciones del oficial de cumplimiento.');
            $table->string('approver', 20)->nullable()->comment('Quién aprueba, fijado al enviar: commercial (Dirección Comercial), management (Gerencia, PEP) o council (Consejo de Administración por acta, asociados).');
            $table->foreignId('approved_by')->nullable()->comment('Usuario que aprobó en el sistema o registró la firma física de la aprobación.')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->comment('Fecha en que quedó aprobada.');
            $table->string('approved_position', 150)->nullable()->comment('Cargo de quien aprobó o registró la aprobación, al momento de firmar.');
            $table->boolean('approval_in_system')->nullable()->comment('La aprobación se firmó en el sistema (true) o se registró la firma física de Gerencia (false).');
            $table->date('approval_signed_on')->nullable()->comment('Fecha de la firma de aprobación (en el sistema o en papel).');
            $table->text('approval_observations')->nullable()->comment('Observaciones de la aprobación.');
            $table->string('council_minutes_number', 30)->nullable()->comment('Número del acta del Consejo de Administración que aprobó al cliente asociado.');
            $table->date('council_minutes_date')->nullable()->comment('Fecha del acta del Consejo de Administración.');
            $table->foreignId('rejected_by')->nullable()->comment('Usuario que rechazó el formato.')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->comment('Fecha del rechazo.');
            $table->text('rejection_reason')->nullable()->comment('Motivo del rechazo (se conserva al corregir).');

            $table->auditColumns();
            $table->unique(['customer_id', 'number'], 'sales_customer_versions_number_unique');
        });

        Schema::create('sales_customer_legacy_updates', function (Blueprint $table): void {
            $table->comment('Actualizaciones del formato del cliente registradas en el sistema anterior: solo el año y la fecha.');
            $table->id()->comment('Identificador del registro.');
            $table->foreignId('customer_id')->comment('Cliente.')->constrained('sales_customers')->cascadeOnDelete();
            $table->unsignedSmallInteger('year')->comment('Año calendario de la actualización.');
            $table->date('updated_on')->nullable()->comment('Fecha de la actualización, si se conoce.');
            $table->auditColumns();
            $table->unique(['customer_id', 'year'], 'sales_customer_legacy_updates_year_unique');
        });

        Schema::table('sales_customers', function (Blueprint $table): void {
            $table->foreign('current_version_id', 'sales_customers_current_version_foreign')
                ->references('id')->on('sales_customer_versions')->nullOnDelete();
        });

        Schema::create('sales_customer_contacts', function (Blueprint $table): void {
            $table->comment('Contactos de pedidos y facturación electrónica de una versión del formato de clientes.');
            $table->id()->comment('Identificador del contacto.');
            $table->foreignId('customer_version_id')->comment('Versión del formulario.')->constrained('sales_customer_versions')->cascadeOnDelete();
            $table->string('role', 30)->comment('Fila del formato: orders_primary, orders_secondary o billing.');
            $table->string('name', 150)->nullable()->comment('Nombre de la persona.');
            $table->string('job_title', 100)->nullable()->comment('Cargo de la persona.');
            $table->string('phone', 50)->nullable()->comment('Teléfono o celular.');
            $table->string('email', 150)->nullable()->comment('Correo electrónico.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
            $table->unique(['customer_version_id', 'role'], 'sales_customer_contacts_role_unique');
        });

        Schema::create('sales_customer_shareholders', function (Blueprint $table): void {
            $table->comment('Propietarios, consorciados o accionistas con participación de 5 % o más (cliente persona jurídica).');
            $table->id()->comment('Identificador del accionista.');
            $table->foreignId('customer_version_id')->comment('Versión del formulario.')->constrained('sales_customer_versions')->cascadeOnDelete();
            $table->string('document_type', 5)->comment('Tipo de documento del accionista.');
            $table->string('identification', 20)->comment('Número de identificación del accionista.');
            $table->string('name', 255)->comment('Nombre completo o razón social.');
            $table->string('legal_representative_name', 255)->nullable()->comment('Representante legal, si el accionista es persona jurídica.');
            $table->string('legal_representative_identification', 20)->nullable()->comment('Identificación del representante legal del accionista.');
            $table->decimal('ownership_percentage', 5, 2)->nullable()->comment('Porcentaje de participación (vacío = no informado: socios de la carga inicial).');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('sales_customer_pep_relatives', function (Blueprint $table): void {
            $table->comment('Grupo básico familiar como PEP del cliente y la persona PEP con quien tiene relación (Es PEP, cargo y fin del cargo).');
            $table->id()->comment('Identificador del registro.');
            $table->foreignId('customer_version_id')->comment('Versión del formulario.')->constrained('sales_customer_versions')->cascadeOnDelete();
            $table->string('document_type', 5)->comment('Tipo de documento del familiar o relacionado.');
            $table->string('identification', 20)->comment('Número de documento.');
            $table->string('name', 255)->comment('Nombres y apellidos.');
            $table->string('relationship', 100)->comment('Parentesco o relación, desde Características (provider_relationship).');
            $table->boolean('is_pep')->default(false)->comment('La persona es PEP (columna "Es PEP" del formato).');
            $table->string('public_office', 150)->nullable()->comment('Cargo del PEP.');
            $table->date('pep_ends_on')->nullable()->comment('Fecha de finalización en el cargo PEP; vacía si sigue vigente.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('sales_customer_documents', function (Blueprint $table): void {
            $table->comment('Anexos de una versión del formato de clientes (identificación, cámara de comercio, RUT, acuerdo de creación).');
            $table->id()->comment('Identificador del anexo.');
            $table->foreignId('customer_version_id')->comment('Versión del formulario.')->constrained('sales_customer_versions')->cascadeOnDelete();
            $table->string('type', 150)->comment('Tipo de anexo: texto de la opción de la característica customer_document_type.');
            $table->string('path', 255)->comment('Ruta del archivo en el disco privado local.');
            $table->string('original_name', 255)->comment('Nombre original del archivo cargado.');
            $table->date('issued_on')->nullable()->comment('Fecha de expedición (obligatoria para la cámara de comercio: vigencia de 3 meses).');
            $table->foreignId('uploaded_by')->nullable()->comment('Usuario que cargó el anexo (null = el cliente desde el enlace de actualización).')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->comment('Fecha de carga.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('sales_customer_form_invitations', function (Blueprint $table): void {
            $table->comment('Enlaces enviados al cliente para diligenciar y firmar su formato de vinculación (FO-300-14 / FO-300-36) sin usuario.');
            $table->id()->comment('Identificador del enlace.');
            $table->foreignId('customer_version_id')->comment('Versión en Borrador que diligencia el cliente.')
                ->constrained('sales_customer_versions')->cascadeOnDelete();
            $table->string('email', 255)->comment('Correo del cliente al que se envió el enlace y llegan los códigos.');
            $table->char('token_hash', 64)->unique()->comment('Huella SHA-256 del token secreto del enlace (el token no se guarda).');
            $table->timestamp('expires_at')->comment('Fecha y hora en que el enlace deja de funcionar.');
            $table->foreignId('sent_by')->nullable()->comment('Usuario que envió el enlace (recibe el aviso al terminar).')
                ->constrained('users')->nullOnDelete();
            $table->string('code_hash', 255)->nullable()->comment('Hash del código de 6 dígitos vigente (null = sin código pendiente).');
            $table->timestamp('code_expires_at')->nullable()->comment('Vencimiento del código vigente.');
            $table->unsignedTinyInteger('code_attempts')->default(0)->comment('Intentos fallidos del código vigente.');
            $table->timestamp('opened_at')->nullable()->comment('Primera vez que el cliente confirmó su identidad con el código.');
            $table->timestamp('completed_at')->nullable()->comment('Fecha y hora en que el cliente firmó y envió el formato.');
            $table->string('completed_ip', 45)->nullable()->comment('Dirección IP desde la que el cliente firmó.');
            $table->string('completed_user_agent', 255)->nullable()->comment('Navegador desde el que el cliente firmó.');
            $table->timestamp('revoked_at')->nullable()->comment('Fecha en que se anuló el enlace (anulado o reemplazado por un reenvío).');
            $table->auditColumns();
            $table->index(['customer_version_id', 'completed_at'], 'sales_customer_invitations_version_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_customer_form_invitations');
        Schema::dropIfExists('sales_customer_documents');
        Schema::dropIfExists('sales_customer_pep_relatives');
        Schema::dropIfExists('sales_customer_shareholders');
        Schema::dropIfExists('sales_customer_contacts');
        Schema::table('sales_customers', fn (Blueprint $table) => $table->dropForeign('sales_customers_current_version_foreign'));
        Schema::dropIfExists('sales_customer_legacy_updates');
        Schema::dropIfExists('sales_customer_versions');
        Schema::dropIfExists('sales_customers');
    }
};
