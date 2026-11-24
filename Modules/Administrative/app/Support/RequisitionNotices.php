<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\Notifier;
use Illuminate\Support\Collection;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Requisition;

/**
 * Avisos del ciclo de las requisiciones (especificación, sección 9.2, ampliada el 2026-11-19 y el 2026-11-20): a
 * quién, con qué texto y por qué canal. Campana siempre; correo en la extraordinaria enviada, el fin de la
 * revisión, el plazo vencido, la entrega y el recibido con novedad. Se llaman después de guardar, fuera de las
 * transacciones.
 */
final class RequisitionNotices
{
    public function __construct(private readonly RequisitionReviewRules $rules) {}

    /** Enviada: al director (correo si es extraordinaria); sin aprobador configurado, a Administrativa. */
    public function submitted(Requisition $requisition): void
    {
        $employee = $this->employee($requisition);
        $approvers = $this->rules->approvers($requisition);
        $extraordinary = $requisition->type === RequisitionType::Extraordinary;
        $label = $this->label($requisition);

        if ($approvers->isEmpty()) {
            Notifier::send($this->rules->managers(), new SystemNotice(
                'Requisición sin aprobador',
                "{$label} de {$employee?->fullName()} no tiene director que la revise. Asigna el director del proceso en Procesos.",
                route('my-requisitions.show', $requisition), 'bi-exclamation-triangle', true,
            ));

            return;
        }

        Notifier::send($approvers, new SystemNotice(
            $extraordinary ? 'Requisición extraordinaria por revisar' : 'Requisición por revisar',
            "{$employee?->fullName()} envió {$label}. Plazo de revisión: {$requisition->review_deadline_on?->format('d/m/Y')}.",
            route('requisition-reviews.show', $requisition), 'bi-inbox', $extraordinary,
        ));
    }

    /** Administrativa habilitó una extraordinaria: al empleado. */
    public function extraordinaryEnabled(Requisition $requisition): void
    {
        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Requisición extraordinaria habilitada',
            "Ya puedes llenar y enviar {$this->label($requisition)}.",
            route('my-requisitions.show', $requisition), 'bi-lightning-charge',
        ));
    }

    /** Devuelta a borrador: al empleado, con el comentario. */
    public function reverted(Requisition $requisition, ?string $comment): void
    {
        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Requisición devuelta a borrador',
            "{$this->label($requisition)} volvió a borrador: corrígela y envíala de nuevo.".(filled($comment) ? " Motivo: {$comment}" : ''),
            route('my-requisitions.show', $requisition), 'bi-arrow-counterclockwise',
        ));
    }

    /** Fin de la revisión (aprobada, ajustada, rechazada o aprobada por vencimiento): al empleado, con correo. */
    public function reviewed(Requisition $requisition): void
    {
        $result = match ($requisition->status) {
            RequisitionStatus::Rejected => 'fue rechazada',
            RequisitionStatus::Adjusted => 'fue aprobada con ajustes en las cantidades',
            default => $requisition->approved_on_expiry ? 'fue aprobada tal como la pediste (venció el plazo de revisión)' : 'fue aprobada',
        };

        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Revisión de tu requisición',
            "{$this->label($requisition)} {$result}.".(filled($requisition->review_comment) ? " Motivo: {$requisition->review_comment}" : ''),
            route('my-requisitions.show', $requisition), $requisition->status === RequisitionStatus::Rejected ? 'bi-x-circle' : 'bi-check2-circle', true,
        ));
    }

    /** Entrega registrada: al empleado, con correo, para que confirme el recibido. */
    public function delivered(Requisition $requisition, Delivery $delivery): void
    {
        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Entrega de tu requisición',
            "Administrativa despachó {$this->label($requisition)} el {$delivery->delivered_on->format('d/m/Y')}. Cuando la recibas, confirma el recibido: mientras no lo hagas no podrás hacer otra requisición.",
            route('my-requisitions.show', $requisition), 'bi-truck', true,
        ));
    }

    /**
     * Recibido confirmado: con novedad, a Administrativa (con correo); registrado por Administrativa, al empleado.
     */
    public function received(Requisition $requisition, Delivery $delivery): void
    {
        if ($delivery->receipt_issue !== null) {
            Notifier::send($this->rules->managers(), new SystemNotice(
                'Recibido con novedad',
                "{$this->employee($requisition)?->fullName()} recibió {$this->label($requisition)} con novedad: {$delivery->receipt_issue}. {$delivery->receipt_observations}",
                route('my-requisitions.show', $requisition), 'bi-exclamation-triangle', true,
            ));
        }

        if ($delivery->received_on_behalf) {
            Notifier::send([$this->employee($requisition)], new SystemNotice(
                'Recibido registrado por Administrativa',
                "Administrativa registró el recibido de {$this->label($requisition)}. {$delivery->receipt_observations}",
                route('my-requisitions.show', $requisition), 'bi-box-seam',
            ));
        }
    }

    /**
     * Prórroga otorgada: a los aprobadores de las requisiciones cubiertas.
     *
     * @param  Collection<int, Requisition>  $requisitions
     */
    public function extended(Collection $requisitions, string $endsOn): void
    {
        $first = $requisitions->first();

        if ($first === null) {
            return;
        }

        $numbers = $requisitions->map(fn (Requisition $requisition): string => $requisition->number())->implode(', ');

        Notifier::send($this->rules->approvers($first), new SystemNotice(
            'Prórroga de la revisión',
            "Administrativa amplió hasta el {$endsOn} el plazo para revisar: {$numbers}.",
            route('requisition-reviews.index'), 'bi-hourglass-split',
        ));
    }

    /**
     * Plazo de revisión vencido: un aviso por aprobador con sus requisiciones y uno a Administrativa con todas.
     *
     * @param  Collection<int, Requisition>  $requisitions
     */
    public function expired(Collection $requisitions): void
    {
        if ($requisitions->isEmpty()) {
            return;
        }

        /** @var array<int, list<string>> $byApprover */
        $byApprover = [];

        foreach ($requisitions as $requisition) {
            foreach ($this->rules->approverIds($requisition) as $approverId) {
                $byApprover[$approverId][] = $requisition->number();
            }
        }

        foreach (User::query()->whereKey(array_keys($byApprover))->get() as $approver) {
            Notifier::send([$approver], new SystemNotice(
                'Venció el plazo de revisión',
                'Ya no puedes revisar: '.implode(', ', $byApprover[$approver->id]).'. Administrativa puede darte una prórroga.',
                route('requisition-reviews.index'), 'bi-alarm', true,
            ));
        }

        Notifier::send($this->rules->managers(), new SystemNotice(
            'Requisiciones con la revisión vencida',
            'Venció el plazo de revisión de '.$requisitions->count().' requisición(es): '
                .$requisitions->map(fn (Requisition $requisition): string => $requisition->number())->implode(', ')
                .'. Da una prórroga o apruébalas tal como se pidieron.',
            route('supply-periods.requisitions'), 'bi-alarm', true,
        ));
    }

    /** Siempre el usuario completo: la pantalla puede traer la relación con pocas columnas (sin email). */
    private function employee(Requisition $requisition): ?User
    {
        return User::query()->find($requisition->user_id);
    }

    private function label(Requisition $requisition): string
    {
        $requisition->loadMissing('period:id,name');

        return "la requisición {$requisition->number()} de {$requisition->category} ({$requisition->period?->name})";
    }
}
