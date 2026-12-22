<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Status;
use App\Models\Process;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

/**
 * Siembra los procesos reales de la organización (doc/Listado de Procesos.txt).
 * Farmacia pertenece a Logística y Operaciones. Los directores se asignan después con
 * ProcessDirectorSeeder (hoja processes de DB.xlsx) o en pantalla.
 *
 * Idempotente: crea solo los que faltan (por nombre) y no cambia estado ni director de los existentes.
 */
final class ProcessSeeder extends Seeder
{
    /**
     * Nombres exactos de los procesos: UserSeeder y ProcessDirectorSeeder los buscan por este texto.
     * Gerencia, Administrativo y Comercial son procesos fijos que nunca se eliminan (Process::usageReason()).
     */
    public const PROCESSES = [
        'Gerencia',
        'Administrativo',
        'Financiero',
        'Comercial',
        'Logística y Operaciones',
    ];

    /** Crea cada proceso faltante como Activo. */
    public function run(): void
    {
        foreach (self::PROCESSES as $name) {
            Process::firstOrCreate(['name' => $name], ['status' => Status::Active]);
        }
    }

    /**
     * Procesos reales ya sembrados, para reciclarlos en factories (y para que UserSeeder valide
     * la columna process de la hoja users).
     *
     * @return Collection<int, Process>
     */
    public static function seeded(): Collection
    {
        return Process::whereIn('name', self::PROCESSES)->get();
    }
}
