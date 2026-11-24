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
 */
class KardexDemoSeeder extends Seeder
{
    public function run(RegisterKardexMovement $register): void
    {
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

            for ($i = 0; $i < random_int(2, 6); $i++) {
                $date = $date->addDays(random_int(5, 20));
                if ($date->isFuture()) {
                    break;
                }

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
