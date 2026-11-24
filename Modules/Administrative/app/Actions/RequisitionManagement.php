<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\PeriodStatus;
use Modules\Administrative\App\Enums\RequisitionItemDeliveryStatus;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;

/**
 * Inicio de la gestión de las requisiciones aprobadas (paso 9), por período y categoría.
 *
 * Reglas (decisiones del 2026-11-20):
 * - Se inicia después del corte y solo si no quedan requisiciones Enviadas sin revisar en ese período y categoría.
 * - Al iniciar se congela cada línea: lo aprobado se reparte entre lo que sale del inventario (`stock_quantity`,
 *   artículos de kardex, según el saldo disponible y en orden de número de requisición) y lo que se compra
 *   (`purchase_quantity`). Las requisiciones pasan a En gestión y queda en su historial quién y cuándo.
 * - No hay tabla propia: "gestión iniciada" = existen requisiciones En gestión o posteriores en el período y la
 *   categoría. Las que se aprueban después (extraordinarias) entran solas con startOne() y se entregan una por una.
 * - Saldo disponible = saldo del kardex − lo de inventario ya comprometido y aún sin entregar.
 */
final class RequisitionManagement
{
    /** Ya se inició la gestión del período y la categoría. */
    public function started(int $periodId, string $category): bool
    {
        return Requisition::query()->where('period_id', $periodId)->where('category', $category)
            ->whereIn('status', RequisitionStatus::managed())->exists();
    }

    /**
     * Motivos que impiden iniciar la gestión (vacío = se puede iniciar).
     *
     * @return list<string>
     */
    public function blockers(Period $period, string $category): array
    {
        $blockers = [];

        if (! $period->cutoffPassed()) {
            $blockers[] = "Aún no pasa el corte del período {$period->name} ({$period->cutoff_on->format('d/m/Y')}).";
        }

        if ($this->started($period->id, $category)) {
            $blockers[] = "La gestión de {$category} en {$period->name} ya se inició.";
        }

        $pending = Requisition::query()->where('period_id', $period->id)->where('category', $category)
            ->where('status', RequisitionStatus::Submitted)->count();

        if ($pending > 0) {
            $blockers[] = "Hay {$pending} requisición(es) enviada(s) sin revisar: el director debe revisarlas o Administrativa aprobarlas al vencer el plazo.";
        }

        $approved = Requisition::query()->where('period_id', $period->id)->where('category', $category)
            ->whereIn('status', RequisitionStatus::approvedPendingManagement())->exists();

        if (! $approved && ! $this->started($period->id, $category)) {
            $blockers[] = "No hay requisiciones aprobadas de {$category} en {$period->name}.";
        }

        return $blockers;
    }

    /**
     * Inicia la gestión del período y la categoría: congela las líneas de las aprobadas y las pasa a En gestión.
     *
     * @return int requisiciones que entraron a la gestión
     */
    public function start(Period $period, string $category): int
    {
        $blockers = $this->blockers($period, $category);

        if ($blockers !== []) {
            throw ValidationException::withMessages(['management' => $blockers[0]]);
        }

        return DB::transaction(function () use ($period, $category): int {
            $requisitions = Requisition::query()->where('period_id', $period->id)->where('category', $category)
                ->whereIn('status', RequisitionStatus::approvedPendingManagement())->orderBy('id')->lockForUpdate()->get();

            $this->freeze($requisitions);

            if ($period->status === PeriodStatus::Open) {
                $period->update(['status' => PeriodStatus::Management]);
            }

            return $requisitions->count();
        });
    }

    /** Una requisición aprobada después de iniciar la gestión de su período y categoría entra sola (se entrega aparte). */
    public function startOne(Requisition $requisition): void
    {
        if (! in_array($requisition->status, RequisitionStatus::approvedPendingManagement(), true)) {
            throw ValidationException::withMessages(['management' => 'Solo entra a la gestión una requisición aprobada.']);
        }

        DB::transaction(fn () => $this->freeze(collect([$requisition])));
    }

    /**
     * Saldo disponible por artículo: saldo del kardex menos lo de inventario comprometido y sin entregar.
     *
     * @param  Collection<int, int>|list<int>  $articleIds
     * @return array<int, int>
     */
    public function availableStock(iterable $articleIds, bool $lock = false): array
    {
        $ids = collect($articleIds)->unique()->values();
        $stock = Article::query()->whereKey($ids)->where('is_stocked', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->pluck('stock_quantity', 'id');

        $committed = RequisitionItem::query()->whereIn('article_id', $ids)
            ->where('delivery_status', RequisitionItemDeliveryStatus::Pending)->get()
            ->groupBy('article_id')->map(fn (Collection $items) => $items->sum(fn (RequisitionItem $item) => $item->deliverableQuantity()));

        return $stock->mapWithKeys(fn ($quantity, $id) => [(int) $id => max(0, (int) $quantity - (int) ($committed[$id] ?? 0))])->all();
    }

    /** @param Collection<int, Requisition> $requisitions */
    private function freeze(Collection $requisitions): void
    {
        $items = RequisitionItem::query()->whereIn('requisition_id', $requisitions->pluck('id'))
            ->orderBy('requisition_id')->orderBy('id')->get();
        $available = $this->availableStock($items->pluck('article_id'), lock: true);

        foreach ($items as $item) {
            $approved = (int) $item->approved_quantity;
            $stock = min($approved, $available[$item->article_id] ?? 0);

            if (isset($available[$item->article_id])) {
                $available[$item->article_id] -= $stock;
            }

            $item->fill([
                'stock_quantity' => $stock,
                'purchase_quantity' => $approved - $stock,
                'delivered_quantity' => 0,
                'not_delivered_quantity' => 0,
                'not_delivered_reason' => null,
            ])->syncDeliveryStatus()->save();
        }

        foreach ($requisitions as $requisition) {
            $requisition->update(['status' => RequisitionStatus::InManagement]);
            $requisition->logs()->create(['action' => RequisitionLogAction::ManagementStarted]);
        }
    }
}
