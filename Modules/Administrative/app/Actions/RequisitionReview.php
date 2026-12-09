<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Models\Process;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Models\ReviewExtension;
use Modules\Administrative\App\Support\RequisitionNotices;

/**
 * Punto único de la revisión del director y del control de su plazo (paso 8, decisiones del 2026-11-19).
 *
 * - El director revisa desde el envío hasta `review_deadline_on`: aprobar (todo lo pedido), ajustar
 *   (cantidades entre 0 y lo pedido, motivo opcional) o rechazar (motivo obligatorio, definitivo).
 * - Administrativa da prórrogas ilimitadas (novedad + observación + nueva fecha) por proceso revisor (el del
 *   director) y período, o por una requisición, y apenas vence el plazo puede aprobar tal como se pidió (también con novedad y observación).
 * - El aviso de plazo vencido se envía una vez por plazo, al abrir las pantallas (no hay cron).
 *
 * La autorización (quién es aprobador, permisos de Administrativa) la hace RequisitionPolicy.
 */
final class RequisitionReview
{
    public function __construct(
        private readonly RequisitionNotices $notices,
        private readonly RequisitionManagement $management,
    ) {}

    /**
     * Aprueba todas las líneas con la cantidad pedida (aprobado = pedido).
     *
     * @return Requisition la requisición Aprobada (o ya En gestión si la gestión de su período y categoría había empezado)
     *
     * @throws ValidationException si no está Enviada, venció el plazo de revisión o no tiene líneas
     */
    public function approve(Requisition $requisition): Requisition
    {
        $this->ensureAwaitingReview($requisition);

        return $this->close($requisition, RequisitionStatus::Approved, RequisitionLogAction::Approved, null, null);
    }

    /**
     * Ajusta las cantidades: [id de línea => cantidad aprobada] entre 0 y la pedida. Si ninguna cambia queda
     * Aprobada; si todas quedan en 0 hay que rechazarla. Una línea en 0 queda sin aprobar (no se entrega ni se
     * compra). Ej. pedido 10 y 4 → aprobado 10 y 2 = "Aprobada con ajustes".
     *
     * @param  array<int|string, int|string|null>  $quantities  cada línea de la requisición debe venir con un entero
     * @param  ?string  $comment  motivo opcional del ajuste (vacío = null)
     * @return Requisition la requisición Aprobada con ajustes, o Aprobada si nada cambió
     *
     * @throws ValidationException si falta una cantidad, no es entera, está fuera de 0..pedida o todas quedan en 0;
     *                             también las de ensureAwaitingReview()
     */
    public function adjust(Requisition $requisition, array $quantities, ?string $comment): Requisition
    {
        $this->ensureAwaitingReview($requisition);
        $items = $requisition->items()->get();
        $approved = [];

        foreach ($items as $item) {
            $value = $quantities[$item->id] ?? null;

            // Válida = numérica, entera (ej. "3" sí, "2.5" no), ≥ 0 y ≤ lo pedido.
            if ($value === null || $value === '' || ! is_numeric($value) || (int) $value != $value || (int) $value < 0 || (int) $value > $item->requested_quantity) {
                throw ValidationException::withMessages(["quantities.{$item->id}" => "La cantidad aprobada debe estar entre 0 y {$item->requested_quantity}."]);
            }

            $approved[$item->id] = (int) $value;
        }

        if (array_sum($approved) === 0) {
            throw ValidationException::withMessages(['quantities' => 'Todas las cantidades quedaron en 0: usa Rechazar e indica el motivo.']);
        }

        // Basta una línea con aprobado distinto de lo pedido para que sea "Aprobada con ajustes".
        $changed = $items->contains(fn (RequisitionItem $item): bool => $approved[$item->id] !== $item->requested_quantity);
        $comment = filled($comment) ? trim((string) $comment) : null;

        return $changed
            ? $this->close($requisition, RequisitionStatus::Adjusted, RequisitionLogAction::Adjusted, $comment, $approved)
            : $this->close($requisition, RequisitionStatus::Approved, RequisitionLogAction::Approved, $comment, null);
    }

    /**
     * Rechaza la requisición (definitivo): motivo obligatorio y todas las cantidades aprobadas en 0.
     *
     * @param  ?string  $comment  motivo del rechazo; lo ve el empleado
     *
     * @throws ValidationException si falta el motivo; también las de ensureAwaitingReview()
     */
    public function reject(Requisition $requisition, ?string $comment): Requisition
    {
        $this->ensureAwaitingReview($requisition);

        if (blank($comment)) {
            throw ValidationException::withMessages(['comment' => 'Escribe el motivo del rechazo: el empleado lo verá.']);
        }

        return $this->close($requisition, RequisitionStatus::Rejected, RequisitionLogAction::Rejected, trim((string) $comment), 'zero');
    }

    /**
     * Administrativa la aprueba tal como se pidió cuando venció el plazo de revisión (novedad y observación).
     * Queda marcada con `approved_on_expiry` y el comentario "Novedad: {novedad}. {observación}".
     *
     * @param  string  $reason  opción de la característica de novedades de prórroga (ReviewExtension::reasonOptions)
     *
     * @throws ValidationException si el plazo no ha vencido (o no está Enviada), la novedad no es válida o falta la
     *                             observación
     */
    public function approveOnExpiry(Requisition $requisition, string $reason, string $observations): Requisition
    {
        if (! $requisition->reviewExpired()) {
            throw ValidationException::withMessages(['requisition' => 'Solo se aprueba por vencimiento una requisición enviada con el plazo de revisión vencido.']);
        }

        $this->ensureReason($reason, $observations);

        return $this->close($requisition, RequisitionStatus::Approved, RequisitionLogAction::ApprovedOnExpiry, "Novedad: {$reason}. {$observations}", null, true);
    }

    /**
     * Prórroga del plazo de revisión: para una requisición o para todas las enviadas del proceso revisor en el
     * período. La nueva fecha no puede ser anterior a hoy y solo amplía (nunca acorta) cada plazo.
     *
     * Plazo nuevo de cada requisición = el mayor entre su plazo actual y la fecha de la prórroga. Además se limpia
     * `expiry_notified_at` para que, si el nuevo plazo también vence, se vuelva a avisar.
     *
     * @param  Process  $reviewProcess  proceso revisor (el del director que revisa)
     * @param  ?Requisition  $requisition  una requisición puntual; null = todas las Enviadas de ese proceso y período
     * @param  string  $reason  opción de la característica review_extension_reason
     * @return Collection<int, Requisition> requisiciones cubiertas
     *
     * @throws ValidationException si la novedad no es válida, falta la observación, la fecha es anterior a hoy, el
     *                             período está cerrado o no hay requisiciones Enviadas que cubrir
     */
    public function extend(Period $period, Process $reviewProcess, ?Requisition $requisition, string $reason, string $observations, CarbonImmutable $endsOn): Collection
    {
        $this->ensureReason($reason, $observations);

        if ($endsOn->lessThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['ends_on' => 'La nueva fecha límite no puede ser anterior a hoy.']);
        }

        if ($period->isClosed()) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} está cerrado."]);
        }

        $covered = Requisition::query()
            ->where('period_id', $period->id)
            ->where('review_process_id', $reviewProcess->id)
            ->where('status', RequisitionStatus::Submitted)
            ->when($requisition, fn ($query) => $query->whereKey($requisition?->id))
            ->get();

        if ($covered->isEmpty()) {
            throw ValidationException::withMessages(['requisition' => 'No hay requisiciones enviadas pendientes de revisión para prorrogar.']);
        }

        DB::transaction(function () use ($period, $reviewProcess, $requisition, $reason, $observations, $endsOn, $covered): void {
            // Registro de la prórroga (requisition_id null = prórroga general del proceso revisor en el período).
            ReviewExtension::query()->create([
                'period_id' => $period->id,
                'review_process_id' => $reviewProcess->id,
                'requisition_id' => $requisition?->id,
                'reason' => $reason,
                'observations' => trim($observations),
                'ends_on' => $endsOn->toDateString(),
            ]);

            foreach ($covered as $item) {
                $current = $item->review_deadline_on;
                $item->update([
                    'review_deadline_on' => $current !== null && $current->greaterThan($endsOn) ? $current : $endsOn,
                    'expiry_notified_at' => null,
                ]);
                $item->logs()->create([
                    'action' => RequisitionLogAction::ExtensionGranted,
                    'comment' => "Hasta el {$endsOn->format('d/m/Y')}. Novedad: {$reason}. ".trim($observations),
                ]);
            }
        });

        $this->notices->extended($covered, $endsOn->format('d/m/Y'));

        return $covered;
    }

    /**
     * Avisa una sola vez (por plazo) las requisiciones enviadas cuyo plazo de revisión venció. Se ejecuta al
     * abrir las pantallas de requisiciones: no hay cron.
     *
     * @return int requisiciones avisadas
     */
    public function notifyExpired(): int
    {
        $expired = Requisition::query()->reviewExpired()->whereNull('expiry_notified_at')->with(['period:id,name'])->get();

        if ($expired->isEmpty()) {
            return 0;
        }

        // Se marca primero: si dos pantallas se abren a la vez, solo una envía el aviso.
        $marked = Requisition::query()->whereKey($expired->modelKeys())->whereNull('expiry_notified_at')->update(['expiry_notified_at' => now()]);

        if ($marked > 0) {
            $this->notices->expired($expired);
        }

        return $marked;
    }

    /**
     * Cierra la revisión: estado, revisor, motivo, cantidades aprobadas (null = las pedidas, 'zero' = todas en 0)
     * e historial; luego avisa al empleado. El revisor es el usuario autenticado (director o, al vencer, Administrativa).
     *
     * @param  array<int, int>|'zero'|null  $approved
     * @param  bool  $onExpiry  true = aprobada por Administrativa al vencer el plazo
     */
    private function close(Requisition $requisition, RequisitionStatus $status, RequisitionLogAction $action, ?string $comment, array|string|null $approved, bool $onExpiry = false): Requisition
    {
        DB::transaction(function () use ($requisition, $status, $action, $comment, $approved, $onExpiry): void {
            foreach ($requisition->items()->get() as $item) {
                $item->update(['approved_quantity' => match (true) {
                    $approved === 'zero' => 0,
                    is_array($approved) => $approved[$item->id],
                    default => $item->requested_quantity,
                }]);
            }

            $requisition->update([
                'status' => $status,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_comment' => $comment,
                'approved_on_expiry' => $onExpiry,
            ]);
            $requisition->logs()->create(['action' => $action, 'comment' => $comment]);

            // Aprobada después de iniciar la gestión de su período y categoría (ej. una extraordinaria): entra sola
            // a la gestión y se entrega aparte.
            if ($status !== RequisitionStatus::Rejected && $this->management->started($requisition->period_id, $requisition->category)) {
                $this->management->startOne($requisition);
            }
        });

        $this->notices->reviewed($requisition);

        return $requisition;
    }

    /**
     * El director solo revisa una requisición Enviada, con líneas y dentro de su plazo de revisión.
     *
     * @throws ValidationException si no cumple alguna de esas condiciones
     */
    private function ensureAwaitingReview(Requisition $requisition): void
    {
        if ($requisition->status !== RequisitionStatus::Submitted) {
            throw ValidationException::withMessages(['requisition' => 'La requisición ya fue revisada o no está enviada.']);
        }

        if ($requisition->reviewExpired()) {
            throw ValidationException::withMessages(['requisition' => 'Venció el plazo de revisión: pide a Administrativa una prórroga.']);
        }

        if ($requisition->items()->doesntExist()) {
            throw ValidationException::withMessages(['requisition' => 'La requisición no tiene artículos.']);
        }
    }

    /**
     * Prórrogas y aprobación por vencimiento exigen una novedad de la lista y una observación escrita.
     *
     * @throws ValidationException si la novedad no está en la lista o la observación está vacía
     */
    private function ensureReason(string $reason, string $observations): void
    {
        if (! array_key_exists($reason, ReviewExtension::reasonOptions())) {
            throw ValidationException::withMessages(['reason' => 'Elige una novedad de la lista.']);
        }

        if (blank($observations)) {
            throw ValidationException::withMessages(['observations' => 'Escribe la observación.']);
        }
    }
}
