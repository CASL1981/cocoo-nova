<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\RequisitionNotices;

/**
 * Punto único de las entregas de una requisición en gestión y de su recibido (paso 9).
 *
 * Reglas (decisiones del 2026-11-20):
 * - Se entrega lo disponible de cada línea: la parte de inventario y lo comprado que ya llegó (recepción de la
 *   orden de compra o compra por caja menor, paso 10). En artículos de kardex cada cantidad registra una salida
 *   a nombre del solicitante (lo comprado entró al kardex al recibirlo); los demás se entregan sin movimiento.
 *   Lo que aún no llega queda "Por comprar".
 * - Lo que no se va a entregar se marca "No entregado" con un motivo (todo lo que falta de la línea). En modo
 *   `single` (una sola entrega), lo que no se entregue de inventario exige ese motivo.
 * - Sin recibido automático: el empleado confirma cada entrega (conforme o con novedad); Administrativa puede
 *   registrarlo por él con observación. Una entrega sin confirmar le impide crear o enviar otra requisición.
 */
final class RequisitionDeliveries
{
    public function __construct(
        private readonly RegisterKardexMovement $kardex,
        private readonly AdministrativeSettings $settings,
        private readonly RequisitionNotices $notices,
    ) {}

    /**
     * Registra una entrega. `$lines` = id de línea => ['quantity' => int, 'reason' => ?string]: cantidad de
     * inventario que se entrega y, si hay motivo, lo que falte de la línea queda "No entregado".
     *
     * @param  array<int|string, array{quantity?: int|string|null, reason?: string|null}>  $lines
     * @return Delivery|null la entrega creada (null si solo se marcaron líneas como no entregadas)
     */
    public function deliver(Requisition $requisition, array $lines, CarbonImmutable|string $deliveredOn, ?string $observations = null): ?Delivery
    {
        if (! in_array($requisition->status, [RequisitionStatus::InManagement, RequisitionStatus::PartiallyDelivered], true)) {
            throw ValidationException::withMessages(['requisition' => 'Solo se entrega una requisición en gestión o entregada parcialmente.']);
        }

        $date = CarbonImmutable::parse($deliveredOn)->startOfDay();

        if ($date->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['delivered_on' => 'La fecha de entrega no puede ser futura.']);
        }

        $items = $requisition->items()->with('article')->get()->keyBy('id');
        $plan = $this->plan($items, $lines);

        $delivery = DB::transaction(function () use ($requisition, $items, $plan, $date, $observations): ?Delivery {
            $delivery = null;

            if (collect($plan)->sum('quantity') > 0) {
                $delivery = $requisition->deliveries()->create(['delivered_on' => $date->toDateString(), 'observations' => filled($observations) ? trim((string) $observations) : null]);
            }

            foreach ($plan as $itemId => $line) {
                $item = $items[$itemId];

                if ($line['quantity'] > 0 && $delivery !== null) {
                    $deliveryItem = $delivery->items()->create(['requisition_item_id' => $item->id, 'quantity' => $line['quantity']]);
                    $article = $item->article ?? Article::query()->findOrFail($item->article_id);

                    if ($article->is_stocked) {
                        $movement = $this->kardex->execute($article, KardexMovementType::Exit, $line['quantity'], $date,
                            "Entrega de la requisición {$requisition->number()}", $requisition->user_id, $deliveryItem);
                        $deliveryItem->update(['kardex_movement_id' => $movement->id]);
                    }

                    $item->delivered_quantity += $line['quantity'];
                }

                if ($line['reason'] !== null) {
                    $item->not_delivered_quantity += $item->remainingQuantity();
                    $item->not_delivered_reason = $line['reason'];
                }

                $item->syncDeliveryStatus()->save();
            }

            $comment = collect($plan)->filter(fn ($line) => $line['reason'] !== null)
                ->map(fn ($line, $id) => "{$items[$id]->article?->name}: no entregado ({$line['reason']})")->implode('. ');
            $requisition->logs()->create(['action' => RequisitionLogAction::Delivered, 'comment' => $comment !== '' ? $comment : null]);
            $this->syncStatus($requisition);

            return $delivery;
        });

        if ($delivery !== null) {
            $this->notices->delivered($requisition, $delivery);
        }

        return $delivery;
    }

    /**
     * Requisiciones de un período y una categoría que tienen algo disponible para entregar (inventario o compra
     * recibida), en orden de número. Base de la entrega masiva del consolidado.
     *
     * @return list<array{requisition: Requisition, lines: int, units: int}>
     */
    public function availableFor(int $periodId, string $category): array
    {
        $requisitions = Requisition::query()->where('period_id', $periodId)->where('category', $category)
            ->whereIn('status', [RequisitionStatus::InManagement, RequisitionStatus::PartiallyDelivered])
            ->with(['items', 'user:id,name,lastname', 'servicePoint:id,code,name'])->orderBy('id')->get();

        $available = [];

        foreach ($requisitions as $requisition) {
            $quantities = $requisition->items->map(fn (RequisitionItem $item) => $item->deliverableQuantity())->filter(fn (int $quantity) => $quantity > 0);

            if ($quantities->isNotEmpty()) {
                $available[] = ['requisition' => $requisition, 'lines' => $quantities->count(), 'units' => (int) $quantities->sum()];
            }
        }

        return $available;
    }

    /**
     * Entrega masiva (decisión del 2026-11-23): registra una entrega por requisición con todo lo disponible de
     * cada línea, con fecha y observación comunes. Cada una pasa por deliver() (kardex, aviso al empleado, recibido
     * propio). Una requisición que falla no detiene las demás: se informa con su motivo.
     *
     * @param  list<int|string>  $requisitionIds
     * @return array{delivered: list<string>, failed: array<string, string>}
     */
    public function deliverAvailable(int $periodId, string $category, array $requisitionIds, CarbonImmutable|string $deliveredOn, ?string $observations = null): array
    {
        if (CarbonImmutable::parse($deliveredOn)->startOfDay()->greaterThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['delivered_on' => 'La fecha de entrega no puede ser futura.']);
        }

        $ids = array_map('intval', $requisitionIds);
        $result = ['delivered' => [], 'failed' => []];

        foreach ($this->availableFor($periodId, $category) as $row) {
            $requisition = $row['requisition'];

            if (! in_array($requisition->id, $ids, true)) {
                continue;
            }

            $lines = [];
            foreach ($requisition->items as $item) {
                if ($item->deliverableQuantity() > 0) {
                    $lines[$item->id] = ['quantity' => $item->deliverableQuantity(), 'reason' => null];
                }
            }

            try {
                $this->deliver($requisition, $lines, $deliveredOn, $observations);
                $result['delivered'][] = $requisition->number();
            } catch (ValidationException $e) {
                $result['failed'][$requisition->number()] = (string) collect($e->errors())->flatten()->first();
            }
        }

        if ($result['delivered'] === [] && $result['failed'] === []) {
            throw ValidationException::withMessages(['requisitions' => 'Elige al menos una requisición con algo disponible para entregar.']);
        }

        return $result;
    }

    /**
     * Confirma el recibido de una entrega. El empleado lo hace por sí mismo; Administrativa por él (`$onBehalf`),
     * con observación obligatoria. Con novedad, la observación también es obligatoria y avisa a Administrativa.
     */
    public function confirmReceipt(Delivery $delivery, ?string $issue = null, ?string $observations = null, bool $onBehalf = false): Delivery
    {
        if ($delivery->isReceived()) {
            throw ValidationException::withMessages(['delivery' => 'Esta entrega ya tiene el recibido confirmado.']);
        }

        $issue = filled($issue) ? trim((string) $issue) : null;
        $observations = filled($observations) ? trim((string) $observations) : null;

        if ($issue !== null && ! array_key_exists($issue, Delivery::receiptIssueOptions())) {
            throw ValidationException::withMessages(['issue' => 'La novedad no existe o está inactiva.']);
        }

        if (($issue !== null || $onBehalf) && $observations === null) {
            throw ValidationException::withMessages(['observations' => $onBehalf
                ? 'Explica por qué registras el recibido por el empleado.'
                : 'Describe la novedad del recibido.']);
        }

        $requisition = Requisition::query()->findOrFail($delivery->requisition_id);

        DB::transaction(function () use ($delivery, $requisition, $issue, $observations, $onBehalf): void {
            $delivery->update([
                'received_at' => now(),
                'received_by' => auth()->id(),
                'received_on_behalf' => $onBehalf,
                'receipt_issue' => $issue,
                'receipt_observations' => $observations,
            ]);

            $comment = collect([
                $onBehalf ? 'Registrado por Administrativa' : null,
                $issue !== null ? "Novedad: {$issue}" : null,
                $observations,
            ])->filter()->implode('. ');

            $requisition->logs()->create([
                'action' => $issue !== null ? RequisitionLogAction::ReceivedWithIssue : RequisitionLogAction::Received,
                'comment' => $comment !== '' ? $comment : null,
            ]);
            $this->syncStatus($requisition);
        });

        $this->notices->received($requisition, $delivery);

        return $delivery;
    }

    /** Primera entrega sin confirmar del empleado (bloquea crear y enviar requisiciones), o null. */
    public function pendingReceiptOf(User|int $employee): ?Delivery
    {
        $id = $employee instanceof User ? $employee->id : $employee;

        return Delivery::query()->pendingReceiptOf($id)->with('requisition')->orderBy('id')->first();
    }

    /** Lanza el error de bloqueo si el empleado tiene una entrega sin confirmar. */
    public function ensureNoPendingReceipt(User|int $employee): void
    {
        $pending = $this->pendingReceiptOf($employee);

        if ($pending !== null) {
            $number = $pending->requisition?->number();

            throw ValidationException::withMessages(['requisition' => "Tienes una entrega sin confirmar ({$number}): confirma el recibido en Mis requisiciones antes de hacer otra requisición."]);
        }
    }

    /**
     * Estado de la requisición según sus líneas y entregas: con algo pendiente, En gestión o Entregada parcial;
     * sin nada pendiente, Entregada mientras falte confirmar alguna entrega, y luego Recibida (o con novedad).
     */
    public function syncStatus(Requisition $requisition): void
    {
        $items = $requisition->items()->where('approved_quantity', '>', 0)->get();
        $deliveries = $requisition->deliveries()->get();
        $pending = $items->contains(fn (RequisitionItem $item) => $item->remainingQuantity() > 0);

        $status = match (true) {
            $pending && $deliveries->isEmpty() => RequisitionStatus::InManagement,
            $pending => RequisitionStatus::PartiallyDelivered,
            $deliveries->isEmpty() || $deliveries->contains(fn (Delivery $delivery) => ! $delivery->isReceived()) => RequisitionStatus::Delivered,
            $deliveries->contains(fn (Delivery $delivery) => $delivery->receipt_issue !== null) => RequisitionStatus::ReceivedWithIssue,
            default => RequisitionStatus::Received,
        };

        $requisition->update(['status' => $status]);
    }

    /**
     * Valida lo que se entrega por línea.
     *
     * @param  Collection<int, RequisitionItem>  $items
     * @param  array<int|string, array{quantity?: int|string|null, reason?: string|null}>  $lines
     * @return array<int, array{quantity: int, reason: string|null}>
     */
    private function plan($items, array $lines): array
    {
        $reasons = RequisitionItem::notDeliveredReasonOptions();
        $single = $this->settings->delivery_mode === 'single';
        $plan = [];

        foreach ($lines as $itemId => $line) {
            $item = $items->get((int) $itemId);

            if ($item === null) {
                throw ValidationException::withMessages(['lines' => 'Una de las líneas no pertenece a la requisición.']);
            }

            $quantity = (int) ($line['quantity'] ?? 0);
            $reason = filled($line['reason'] ?? null) ? trim((string) $line['reason']) : null;
            $deliverable = $item->deliverableQuantity();

            if ($quantity < 0 || $quantity > $deliverable) {
                throw ValidationException::withMessages(["lines.{$item->id}.quantity" => "Entre 0 y {$deliverable} (lo disponible para entregar)."]);
            }

            if ($reason !== null && ! array_key_exists($reason, $reasons)) {
                throw ValidationException::withMessages(["lines.{$item->id}.reason" => 'El motivo no existe o está inactivo.']);
            }

            if ($single && $deliverable > 0 && $quantity < $deliverable && $reason === null) {
                throw ValidationException::withMessages(["lines.{$item->id}.reason" => 'Una sola entrega: indica el motivo de lo que no se entrega.']);
            }

            if ($quantity === 0 && $reason === null) {
                continue;
            }

            if ($item->remainingQuantity() === 0) {
                throw ValidationException::withMessages(["lines.{$item->id}.quantity" => 'Esta línea ya no tiene nada pendiente.']);
            }

            $plan[$item->id] = ['quantity' => $quantity, 'reason' => $reason];
        }

        if ($plan === []) {
            throw ValidationException::withMessages(['lines' => 'Indica al menos una cantidad entregada o un motivo de no entrega.']);
        }

        return $plan;
    }
}
