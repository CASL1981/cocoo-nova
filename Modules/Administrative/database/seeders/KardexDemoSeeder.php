<?php

namespace Modules\Administrative\Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Models\Article;

/**
 * DATOS DE PRUEBA (2026-11-17): el usuario aún no tiene los saldos reales del kardex. A cada artículo
 * de inventario propio sin movimientos le crea un saldo inicial, un stock mínimo y algunas entradas y
 * salidas aleatorias en orden cronológico. Nunca corre en producción (AdministrativeDatabaseSeeder lo
 * omite); los saldos reales se cargarán con la importación de saldos iniciales.
 *
 * Idempotente por artículo: solo toma artículos is_stocked sin ningún movimiento, así que volver a correrlo
 * no duplica saldos. Todos los movimientos pasan por RegisterKardexMovement (mismas reglas que la pantalla).
 */
class KardexDemoSeeder extends Seeder
{
    /**
     * Genera el kardex ficticio. Valores aleatorios y su porqué:
     * - min_stock: 5 a 20 si la hoja no lo trae (para que algunos artículos muestren la alerta de reponer).
     * - Saldo inicial: 20 a 200 unidades, fechado el día 1 del mes de hace 4 meses (ej. hoy 10/12/2026 → 01/08/2026).
     * - Luego de 2 a 6 movimientos, cada uno 5 a 20 días después del anterior; se detiene al llegar a una fecha
     *   futura (RegisterKardexMovement no acepta fechas futuras).
     * - Cada movimiento es salida con probabilidad 2/3 (random_int(0, 2) > 0) si hay saldo y usuarios activos,
     *   y si no, entrada de 10 a 60 unidades.
     * - Salida: 1 a ⌊saldo / 3⌋ unidades (mínimo 1), así el saldo nunca queda negativo. Ej. saldo 90 → 1 a 30.
     *   Se registra a nombre de un usuario activo al azar (received_by es obligatorio en las salidas).
     */
    public function run(RegisterKardexMovement $register): void
    {
        // Posibles receptores de las salidas: cualquier usuario activo.
        $receivers = User::query()->where('status', UserStatus::Active)->pluck('id')->all();
        $start = CarbonImmutable::today()->subMonths(4)->startOfMonth();
        $created = 0;

        $articles = Article::query()->where('is_stocked', true)->whereDoesntHave('kardexMovements')->get();

        foreach ($articles as $article) {
            // Respeta el stock mínimo definido en DB.xlsx (ej. caja para archivo: 10); solo lo inventa si falta.
            if ($article->min_stock === null) {
                $article->min_stock = random_int(5, 20);
                $article->save();
            }

            $register->execute($article, KardexMovementType::Opening, random_int(20, 200), $start, 'Saldo inicial (datos de prueba)');
            $date = $start;

            // Número de movimientos sorteado una sola vez (entre 2 y 6, uniforme).
            $movements = random_int(2, 6);
            for ($i = 0; $i < $movements; $i++) {
                $date = $date->addDays(random_int(5, 20));
                if ($date->isFuture()) {
                    break;
                }

                // stock_quantity está al día: RegisterKardexMovement actualiza también esta instancia del artículo.
                if ($receivers !== [] && $article->stock_quantity > 0 && random_int(0, 2) > 0) {
                    $register->execute($article, KardexMovementType::Exit, random_int(1, max(1, intdiv($article->stock_quantity, 3))), $date,
                        'Requisición de prueba', $receivers[array_rand($receivers)]);
                } else {
                    $register->execute($article, KardexMovementType::Entry, random_int(10, 60), $date, 'Compra de prueba');
                }
            }

            $created++;
        }

        $this->command->info("Kardex de prueba creado para {$created} artículo(s).");
    }
}
