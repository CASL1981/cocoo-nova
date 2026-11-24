<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionLog;
use Modules\Administrative\App\Support\RequisitionNotices;
use Modules\Administrative\App\Support\RequisitionReviewRules;

/**
 * Punto único del ciclo de una requisición antes de la revisión: crear, habilitar extraordinaria, enviar,
 * devolver a borrador y marcar "No enviada". Cada acción queda en el historial (RequisitionLog) y avisa a
 * quien corresponde (RequisitionNotices). La autorización por permiso la hace la Policy; aquí viven las reglas
 * de negocio (decisiones del usuario del 2026-11-18). La revisión del director está en RequisitionReview.
 */
final class RequisitionWorkflow
{
    public function __construct(
        private readonly RequisitionReviewRules $rules,
        private readonly RequisitionNotices $notices,
        private readonly RequisitionDeliveries $deliveries,
    ) {}

    /**
     * El empleado crea su requisición ordinaria del período para una categoría (una por categoría). Con una
     * entrega sin confirmar no puede crearla (no hay recibido automático: decisión del 2026-11-20).
     */
    public function create(User $employee, Period $period, string $category): Requisition
    {
        $this->ensureCanRequest($employee);
        $this->ensureCategory($category);
        $this->deliveries->ensureNoPendingReceipt($employee);

        if (! $period->acceptsOrdinaryRequisitions()) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} no recibe requisiciones: ya pasó el corte o no ha empezado."]);
        }

        $exists = Requisition::query()->where('period_id', $period->id)->where('user_id', $employee->id)
            ->where('category', $category)->where('type', RequisitionType::Ordinary)->exists();

        if ($exists) {
            throw ValidationException::withMessages(['category' => "Ya tienes una requisición de {$category} en {$period->name}."]);
        }

        return $this->open($employee, $period, $category, RequisitionType::Ordinary, null, RequisitionLogAction::Created);
    }

    /** Administrativa habilita una extraordinaria para un empleado puntual, con justificación obligatoria. */
    public function enableExtraordinary(User $employee, Period $period, string $category, string $justification): Requisition
    {
        $this->ensureCanRequest($employee);
        $this->ensureCategory($category);

        if ($period->isClosed()) {
            throw ValidationException::withMessages(['period' => "El período {$period->name} está cerrado."]);
        }

        if (blank($justification)) {
            throw ValidationException::withMessages(['justification' => 'Escribe la justificación de la requisición extraordinaria.']);
        }

        $requisition = $this->open($employee, $period, $category, RequisitionType::Extraordinary, trim($justification), RequisitionLogAction::ExtraordinaryEnabled);
        $this->notices->extraordinaryEnabled($requisition);

        return $requisition;
    }

    /**
     * El empleado envía su requisición: en borrador editable y con al menos una línea. Fija el proceso revisor
     * (el suyo, o Gerencia si es el director) y la fecha límite de revisión, y avisa al director.
     */
    public function submit(Requisition $requisition): Requisition
    {
        $requisition->loadMissing('period');

        if (! $requisition->isEditable()) {
            throw ValidationException::withMessages(['requisition' => 'La requisición no se puede enviar: no está en borrador o ya pasó la fecha de corte.']);
        }

        if ($requisition->items()->doesntExist()) {
            throw ValidationException::withMessages(['requisition' => 'Agrega al menos un artículo antes de enviar.']);
        }

        // También bloquea enviar (ej. una extraordinaria habilitada por Administrativa) con un recibido pendiente.
        $this->deliveries->ensureNoPendingReceipt($requisition->user_id);

        // Siempre el usuario completo: la pantalla puede traer la relación con pocas columnas (sin process_id).
        $employee = User::query()->find($requisition->user_id) ?? throw ValidationException::withMessages(['requisition' => 'La requisición no tiene empleado.']);
        $period = $requisition->period ?? throw ValidationException::withMessages(['requisition' => 'La requisición no tiene período.']);

        DB::transaction(function () use ($requisition, $employee, $period): void {
            $requisition->update([
                'status' => RequisitionStatus::Submitted,
                'submitted_at' => now(),
                'review_process_id' => $this->rules->reviewProcessFor($employee)?->id,
                'review_deadline_on' => $this->rules->deadlineFor($period, CarbonImmutable::today()),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_comment' => null,
                'approved_on_expiry' => false,
                'expiry_notified_at' => null,
            ]);
            $requisition->items()->update(['approved_quantity' => null]);
            $this->log($requisition, RequisitionLogAction::Submitted);
        });

        $this->notices->submitted($requisition);

        return $requisition;
    }

    /**
     * Devuelve una requisición enviada a borrador (permiso reverse de Administrativa). Después del corte el
     * comentario es obligatorio y la requisición queda reabierta para que el empleado la corrija y reenvíe.
     */
    public function revert(Requisition $requisition, ?string $comment): Requisition
    {
        $requisition->loadMissing('period');
        $period = $requisition->period;

        if ($requisition->status !== RequisitionStatus::Submitted || $period === null || $period->isClosed()) {
            throw ValidationException::withMessages(['comment' => 'Solo se devuelve a borrador una requisición enviada de un período no cerrado.']);
        }

        $afterCutoff = $period->cutoffPassed();

        if ($afterCutoff && blank($comment)) {
            throw ValidationException::withMessages(['comment' => 'Ya pasó la fecha de corte: escribe por qué la devuelves a borrador.']);
        }

        $comment = filled($comment) ? trim((string) $comment) : null;

        DB::transaction(function () use ($requisition, $comment, $afterCutoff): void {
            $requisition->update([
                'status' => RequisitionStatus::Draft,
                'reopened_at' => $afterCutoff ? now() : $requisition->reopened_at,
            ]);
            $this->log($requisition, RequisitionLogAction::Reverted, $comment);
        });

        $this->notices->reverted($requisition, $comment);

        return $requisition;
    }

    /**
     * Las ordinarias que siguen en borrador cuando ya pasó el corte quedan "No enviada" (salvo las devueltas
     * después del corte). Se ejecuta al abrir Mis requisiciones y el listado de Administrativa: no hay cron.
     *
     * @return int requisiciones marcadas
     */
    public function markUnsubmitted(): int
    {
        $today = CarbonImmutable::today()->toDateString();
        $ids = Requisition::query()
            ->where('status', RequisitionStatus::Draft)
            ->where('type', RequisitionType::Ordinary)
            ->whereNull('reopened_at')
            ->whereHas('period', fn ($query) => $query->whereDate('cutoff_on', '<', $today))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($ids): void {
            Requisition::query()->whereKey($ids)->update(['status' => RequisitionStatus::NotSubmitted]);
            foreach ($ids as $id) {
                RequisitionLog::query()->create(['requisition_id' => $id, 'action' => RequisitionLogAction::MarkedNotSubmitted]);
            }
        });

        return $ids->count();
    }

    private function open(User $employee, Period $period, string $category, RequisitionType $type, ?string $justification, RequisitionLogAction $action): Requisition
    {
        return DB::transaction(function () use ($employee, $period, $category, $type, $justification, $action): Requisition {
            $requisition = Requisition::query()->create([
                'period_id' => $period->id,
                'user_id' => $employee->id,
                'category' => $category,
                'process_id' => $employee->process_id,
                'service_point_id' => $employee->service_point_id,
                'type' => $type,
                'justification' => $justification,
                'status' => RequisitionStatus::Draft,
            ]);
            $this->log($requisition, $action, $justification);

            return $requisition->setRelation('user', $employee);
        });
    }

    private function ensureCanRequest(User $employee): void
    {
        if (! $employee->can_request_supplies || $employee->status !== UserStatus::Active) {
            throw ValidationException::withMessages(['user' => 'El usuario no está habilitado para hacer requisiciones.']);
        }
    }

    private function ensureCategory(string $category): void
    {
        if (! array_key_exists($category, Article::categoryOptions())) {
            throw ValidationException::withMessages(['category' => 'La categoría no existe o está inactiva.']);
        }
    }

    private function log(Requisition $requisition, RequisitionLogAction $action, ?string $comment = null): void
    {
        $requisition->logs()->create(['action' => $action, 'comment' => $comment]);
    }
}
