<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usuarios del sistema, tokens de restablecimiento de contraseña y sesiones.
 *
 * Las columnas que apuntan a tablas creadas después (rol, sede, proceso y cargo) se declaran
 * aquí sin restricción; sus llaves foráneas están en 2026_11_07_100000_add_foreign_keys_to_users_table
 * porque users y processes se referencian entre sí (director del proceso ↔ proceso del usuario).
 */
return new class extends Migration
{
    /**
     * Crea users, password_reset_tokens y sessions.
     *
     * Valores por defecto de users: status 'active' (UserStatus::Active), can_request_supplies false (el
     * Administrador lo habilita usuario por usuario) y must_change_password false (el sistema lo enciende al
     * asignar una contraseña temporal). Los JSON dashboard_shortcuts y mail_opt_outs en null significan
     * "configuración predeterminada" (DashboardShortcuts::DEFAULT_KEYS y todos los correos activos).
     * auditColumns() agrega created_at/updated_at, deleted_at y created_by/updated_by/deleted_by comentados.
     *
     * sessions.user_id es un índice sin llave foránea (tabla estándar de Laravel): una sesión de invitado
     * no tiene usuario.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->comment('Usuarios que ingresan al sistema; su rol primario, sede, proceso y cargo definen permisos y aprobaciones.');
            $table->id()->comment('Identificador del usuario.');
            $table->string('identification')->unique()->comment('Número de identificación del usuario.');
            $table->string('name')->comment('Nombres del usuario.');
            $table->string('lastname')->comment('Apellidos del usuario.');
            $table->unsignedBigInteger('process_id')->nullable()->comment('Proceso (área) al que pertenece el usuario.');
            $table->unsignedBigInteger('position_id')->nullable()->comment('Cargo del usuario: opción de la característica Cargos de Talento Humano.');
            $table->boolean('can_request_supplies')->default(false)
                ->comment('Habilita al usuario para hacer requisiciones de aseo, papelería y cafetería; lo administra el Administrador.');
            $table->string('email')->unique()->comment('Correo electrónico con el que ingresa.');
            $table->string('status')->default('active')->comment('Estado del usuario: active o inactive.');
            // No va en $fillable a propósito: solo el propio sistema la cambia, nunca un formulario.
            $table->boolean('must_change_password')->default(false)->comment('Obliga a cambiar la contraseña en el siguiente ingreso.');
            $table->unsignedBigInteger('role_id')->nullable()->comment('Rol primario que se muestra en la interfaz (sincronizado con Spatie).');
            $table->unsignedBigInteger('service_point_id')->nullable()->comment('Sede (centro de costos) donde trabaja el usuario.');
            $table->unsignedBigInteger('pending_service_point_id')->nullable()
                ->comment('Preferencia de visualización de pendientes: vacío muestra todas las sedes; con valor, solo esa sede destino.');
            $table->json('dashboard_shortcuts')->nullable()
                ->comment('Accesos directos de Inicio elegidos en el perfil (claves del buscador de menús, en orden); null = selección predeterminada.');
            $table->json('mail_opt_outs')->nullable()
                ->comment('Avisos por correo apagados en Mi cuenta → Notificaciones (claves de MailNotification); null = todos activos.');
            $table->string('profile_photo_path', 2048)->nullable()->comment('Ruta de la foto de perfil en el disco público.');
            $table->timestamp('email_verified_at')->nullable()->comment('Fecha de verificación del correo.');
            $table->string('password')->comment('Contraseña cifrada.');
            $table->text('two_factor_secret')->nullable()->comment('Secreto cifrado de la autenticación en dos pasos.');
            $table->text('two_factor_recovery_codes')->nullable()->comment('Códigos de recuperación cifrados de la autenticación en dos pasos.');
            $table->timestamp('two_factor_confirmed_at')->nullable()->comment('Fecha en que se confirmó la autenticación en dos pasos.');
            $table->rememberToken()->comment('Token de "recordarme".');
            $table->auditColumns();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->comment('Tokens de restablecimiento de contraseña.');
            $table->string('email')->primary()->comment('Correo del usuario que pidió el restablecimiento.');
            $table->string('token')->comment('Token cifrado.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del token.');
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->comment('Sesiones activas de los usuarios.');
            $table->string('id')->primary()->comment('Identificador de la sesión.');
            $table->foreignId('user_id')->nullable()->index()->comment('Usuario de la sesión.');
            $table->string('ip_address', 45)->nullable()->comment('Dirección IP.');
            $table->text('user_agent')->nullable()->comment('Navegador del usuario.');
            $table->longText('payload')->comment('Datos de la sesión.');
            $table->integer('last_activity')->index()->comment('Última actividad (marca de tiempo Unix).');
        });
    }

    /**
     * Elimina las tres tablas. En la práctica solo se usa con migrate:fresh: antes deben haberse revertido
     * las migraciones posteriores cuyas llaves foráneas apuntan a users.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
