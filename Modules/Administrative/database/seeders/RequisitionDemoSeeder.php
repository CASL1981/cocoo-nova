<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Seeders;

use App\Enums\Status;
use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Actions\ManageRequisitionLines;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Support\RequisitionReviewRules;

/**
 * DATOS DE PRUEBA (2026-11-19): requisiciones ya revisadas del período anterior al vigente (el último que terminó
 * antes del inicio de Period::active(); ej. el 10/12/2026 el vigente es ENE–FEB 2027, que abre pedidos el 01/12, y
 * el anterior NOV–DIC 2026) para probar "Copiar mi requisición anterior" y los listados. A cada usuario habilitado
 * le crea de 1 a 3 categorías con 3 a 8 artículos activos al azar (respetando el tope del período), en su mayoría
 * Aprobadas, algunas Aprobadas con ajustes y pocas Rechazadas, con su historial. Escribe directo en los modelos
 * porque el período ya cerró su plazo de pedido. Nunca corre en producción (AdministrativeDatabaseSeeder lo omite)
 * y no repite usuario + período + categoría ya creados (en cualquier estado, incluidas las Cerradas de
 * RequisitionHistorySeeder, que corre antes).
 */
final class RequisitionDemoSeeder extends Seeder
{
    /**
     * Crea las requisiciones de prueba. Fechas y probabilidades:
     * - Enviada (submitted_at) 5 días antes del corte del período, a las 9:30; revisada 3 días después.
     *   Ej. corte 20/10/2026 → enviada 15/10/2026 09:30, revisada 18/10/2026 09:30.
     * - Cantidad pedida por línea: 1 a min(tope, 10); sin tope (null) se usa 10.
     * - Resultado de la revisión con un dado de 20 caras: 1 = Rechazada (5 %), 2 a 6 = Aprobada con ajustes (25 %),
     *   7 a 20 = Aprobada (70 %).
     * - approved_quantity: Rechazada 0, Aprobada lo pedido, con ajustes un valor al azar entre 0 y lo pedido.
     * Auth::setUser() deja al solicitante y luego al revisor como usuario actual para que Userstamps y el historial
     * registren a quien corresponde.
     */
    public function run(RequisitionReviewRules $rules): void
    {
        $current = Period::active();
        $period = Period::query()
            ->when($current, fn ($query) => $query->whereDate('ends_on', '<', $current->starts_on->toDateString()))
            ->orderByDesc('starts_on')->first();

        if ($period === null) {
            $this->command->warn('Requisiciones de prueba: no hay un período anterior al vigente.');

            return;
        }

        // Artículos activos agrupados por categoría: una requisición es de una sola categoría.
        $articles = Article::query()->where('status', Status::Active)->get()->groupBy('category');

        if ($articles->isEmpty()) {
            $this->command->warn('Requisiciones de prueba: no hay artículos activos.');

            return;
        }

        $users = User::query()->where('can_request_supplies', true)->where('status', UserStatus::Active)->get();
        $submittedOn = CarbonImmutable::parse($period->cutoff_on)->subDays(5)->setTime(9, 30);
        $created = 0;

        foreach ($users as $user) {
            // De 1 a 3 categorías distintas por usuario (o menos si hay menos categorías).
            $categories = $articles->keys()->shuffle()->take(random_int(1, max(1, min(3, $articles->count()))));

            foreach ($categories as $category) {
                $exists = Requisition::query()->where('period_id', $period->id)->where('user_id', $user->id)->where('category', $category)->exists();

                if ($exists) {
                    continue;
                }

                $saved = DB::transaction(function () use ($user, $period, $category, $articles, $rules, $submittedOn): bool {
                    Auth::setUser($user);
                    // Proceso revisor: el del empleado, o Gerencia si el empleado es el director titular.
                    $process = $rules->reviewProcessFor($user);

                    $requisition = Requisition::query()->create([
                        'period_id' => $period->id, 'user_id' => $user->id, 'category' => $category,
                        'process_id' => $user->process_id, 'service_point_id' => $user->service_point_id,
                        'type' => RequisitionType::Ordinary, 'status' => RequisitionStatus::Submitted,
                        'submitted_at' => $submittedOn, 'review_process_id' => $process?->id,
                        'review_deadline_on' => $period->review_deadline_on,
                    ]);

                    foreach ($articles[$category]->shuffle()->take(random_int(3, 8)) as $article) {
                        // Tope = máximo mensual del artículo × meses del período (null = sin tope). Con tope 0 el
                        // artículo no se puede pedir y se salta; la cantidad nunca supera el tope (2026-12-10).
                        $max = ManageRequisitionLines::maxQuantity($article, $requisition);
                        if ($max === 0) {
                            continue;
                        }

                        $requisition->items()->create([
                            'article_id' => $article->id,
                            'requested_quantity' => random_int(1, min($max ?? 10, 10)),
                            'observations' => random_int(1, 5) === 1 ? 'Datos de prueba' : null,
                        ]);
                    }

                    // Sin ninguna línea posible (todos los artículos con tope 0) no se deja una requisición vacía.
                    if (! $requisition->items()->exists()) {
                        $requisition->forceDelete();

                        return false;
                    }

                    $requisition->logs()->create(['action' => RequisitionLogAction::Created]);
                    $requisition->logs()->create(['action' => RequisitionLogAction::Submitted]);

                    // Revisión del director (o, sin director, queda sin reviewed_by). Toma el primer aprobador
                    // (director o reemplazo vigente con alcance de requisiciones, nunca el solicitante).
                    $reviewerId = $rules->approverIds($requisition)[0] ?? null;
                    $reviewer = $reviewerId === null ? null : User::query()->find($reviewerId);
                    if ($reviewer !== null) {
                        Auth::setUser($reviewer);
                    }

                    $roll = random_int(1, 20);
                    [$status, $action, $comment] = match (true) {
                        $roll === 1 => [RequisitionStatus::Rejected, RequisitionLogAction::Rejected, 'No corresponde a las funciones del área (datos de prueba).'],
                        $roll <= 6 => [RequisitionStatus::Adjusted, RequisitionLogAction::Adjusted, 'Se ajustan cantidades según el consumo del área (datos de prueba).'],
                        default => [RequisitionStatus::Approved, RequisitionLogAction::Approved, null],
                    };

                    // "Con ajustes" como en RequisitionReview::adjust (2026-12-10): solo la primera línea baja (a la
                    // mitad de lo pedido, redondeando hacia abajo; ej. 7 → 4, 1 → 0) y las demás quedan como se
                    // pidieron, así siempre hay un cambio y nunca queda todo en 0.
                    $items = $requisition->items()->orderBy('id')->get()->values();

                    // Una sola línea de 1 unidad no admite ajuste (quedaría todo en 0): se aprueba completa.
                    if ($status === RequisitionStatus::Adjusted && $items->count() === 1 && $items[0]->requested_quantity === 1) {
                        [$status, $action, $comment] = [RequisitionStatus::Approved, RequisitionLogAction::Approved, null];
                    }

                    foreach ($items as $position => $item) {
                        $item->update(['approved_quantity' => match (true) {
                            $status === RequisitionStatus::Rejected => 0,
                            $status === RequisitionStatus::Adjusted && $position === 0 => $item->requested_quantity - max(1, intdiv($item->requested_quantity, 2)),
                            default => $item->requested_quantity,
                        }]);
                    }

                    $requisition->update([
                        'status' => $status, 'reviewed_by' => $reviewer?->id,
                        'reviewed_at' => $submittedOn->addDays(3), 'review_comment' => $comment,
                    ]);
                    $requisition->logs()->create(['action' => $action, 'comment' => $comment]);

                    return true;
                });

                $created += $saved ? 1 : 0;
            }
        }

        // Sin usuario autenticado para los seeders que sigan.
        Auth::forgetUser();
        $this->command->info("Requisiciones de prueba creadas en {$period->name}: {$created}.");
    }
}
