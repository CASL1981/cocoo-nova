<?php

namespace Database\Factories;

use App\Enums\UserStatus;
use App\Models\Process;
use App\Models\Role;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fábrica de usuarios (tabla `users`) para las pruebas. Los usuarios reales salen de la hoja
 * `users` de database/DB.xlsx (UserSeeder).
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Hash de la contraseña "password", calculado una sola vez por ejecución y reutilizado
     * (Hash::make es lento a propósito; repetirlo en cada usuario haría lenta la suite).
     */
    protected static ?string $password;

    /**
     * Estado por defecto: usuario Activo con correo verificado, sin 2FA, que no hace requisiciones
     * (`can_request_supplies` = false), con un proceso y una sede (farmacia) nuevos.
     *
     * Rol: ninguno (2026-12-10). Antes tomaba un rol al azar y heredaba sus permisos, así que una prueba
     * "sin permiso" podía fallar si le tocaba Administrador. Para un rol: withRole($role) o userWith().
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Cédula ficticia de exactamente 9 dígitos (100.000.000–999.999.999).
            'identification' => fake()->unique()->randomNumber(9, true),
            'name' => fake()->name(),
            'lastname' => fake()->lastName(),
            'process_id' => Process::factory(),
            'can_request_supplies' => false,
            'email' => fake()->unique()->safeEmail(),
            'status' => UserStatus::Active,
            'role_id' => null,
            'service_point_id' => ServicePoint::factory(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Usuario con el correo sin verificar.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Usuario con 2FA ya confirmado: secreto ficticio y un único código de recuperación,
     * ambos cifrados como los guarda Fortify (2FA está apagado en config/fortify.php).
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /** Usuario en estado Pendiente. */
    public function pending(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Pending]);
    }

    /** Usuario Inactivo: el middleware `ensure.active` lo bloquea y no aprueba como director. */
    public function inactive(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Inactive]);
    }

    /** Con el rol indicado como primario (UserObserver lo sincroniza a Spatie con sus permisos). */
    public function withRole(Role $role): static
    {
        return $this->state(fn () => ['role_id' => $role->id]);
    }
}
