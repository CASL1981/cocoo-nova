<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de roles (tabla `roles` de Spatie, modelo propio Role) sin permisos.
 *
 * Los roles reales están en RoleSeeder::ROLES; en las pruebas usar actingAsAdmin() o userWith()
 * en lugar de armar permisos a mano.
 *
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    /**
     * Estado por defecto: un cargo ficticio en inglés como nombre único (ej. "Data Entry Clerk")
     * con el guard `web`, el único de la app.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->jobTitle(),
            'guard_name' => 'web',
        ];
    }
}
