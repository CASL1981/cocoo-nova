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
 * DATOS DE PRUEBA (2026-11-19): requisiciones ya revisadas del período anterior al vigente (hoy SEP–OCT 2026)
 * para probar "Copiar mi requisición anterior" y los listados. A cada usuario habilitado le crea de 1 a 3
 * categorías con 3 a 8 artículos activos al azar (respetando el tope del período), en su mayoría Aprobadas,
 * algunas Aprobadas con ajustes y pocas Rechazadas, con su historial. Escribe directo en los modelos porque el período ya
 * cerró su plazo de pedido. Nunca corre en producción y no repite usuario + categoría ya creados.
 */
final class RequisitionDemoSeeder extends Seeder
{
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

        $articles = Article::query()->where('status', Status::Active)->get()->groupBy('category');

        if ($articles->isEmpty()) {
            $this->command->warn('Requisiciones de prueba: no hay artículos activos.');

            return;
        }

        $users = User::query()->where('can_request_supplies', true)->where('status', UserStatus::Active)->get();
        $submittedOn = CarbonImmutable::parse($period->cutoff_on)->subDays(5)->setTime(9, 30);
        $created = 0;

        foreach ($users as $user) {
            $categories = $articles->keys()->shuffle()->take(random_int(1, max(1, min(3, $articles->count()))));

            foreach ($categories as $category) {
                $exists = Requisition::query()->where('period_id', $period->id)->where('user_id', $user->id)->where('category', $category)->exists();

                if ($exists) {
                    continue;
                }

                DB::transaction(function () use ($user, $period, $category, $articles, $rules, $submittedOn): void {
                    Auth::setUser($user);
                    $process = $rules->reviewProcessFor($user);

                    $requisition = Requisition::query()->create([
                        'period_id' => $period->id, 'user_id' => $user->id, 'category' => $category,
                        'process_id' => $user->process_id, 'service_point_id' => $user->service_point_id,
                        'type' => RequisitionType::Ordinary, 'status' => RequisitionStatus::Submitted,
                        'submitted_at' => $submittedOn, 'review_process_id' => $process?->id,
                        'review_deadline_on' => $period->review_deadline_on,
                    ]);

                    foreach ($articles[$category]->shuffle()->take(random_int(3, 8)) as $article) {
                        $max = ManageRequisitionLines::maxQuantity($article, $requisition);
                        $requisition->items()->create([
                            'article_id' => $article->id,
                            'requested_quantity' => random_int(1, max(1, min($max ?? 10, 10))),
                            'observations' => random_int(1, 5) === 1 ? 'Datos de prueba' : null,
                        ]);
                    }

                    $requisition->logs()->create(['action' => RequisitionLogAction::Created]);
                    $requisition->logs()->create(['action' => RequisitionLogAction::Submitted]);

                    // Revisión del director (o, sin director, queda sin reviewed_by).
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

                    foreach ($requisition->items()->get() as $item) {
                        $item->update(['approved_quantity' => match ($status) {
                            RequisitionStatus::Rejected => 0,
                            RequisitionStatus::Adjusted => random_int(0, $item->requested_quantity),
                            default => $item->requested_quantity,
                        }]);
                    }

                    $requisition->update([
                        'status' => $status, 'reviewed_by' => $reviewer?->id,
                        'reviewed_at' => $submittedOn->addDays(3), 'review_comment' => $comment,
                    ]);
                    $requisition->logs()->create(['action' => $action, 'comment' => $comment]);
                });

                $created++;
            }
        }

        Auth::forgetUser();
        $this->command->info("Requisiciones de prueba creadas en {$period->name}: {$created}.");
    }
}
