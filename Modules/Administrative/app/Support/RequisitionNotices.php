<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Enums\MailNotification;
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
 * revisión, el plazo vencido, la entrega y el recibido con novedad, cada uno con su aviso del catálogo
 * App\Enums\MailNotification (el usuario puede apagar los opcionales en Mi cuenta → Notificaciones). Se llaman
 * después de guardar, fuera de las transacciones.
 */
final class RequisitionNotices
{
    public function __construct(private readonly RequisitionReviewRules $rules) {}

    /**
     * Enviada: a los aprobadores del proceso revisor con el plazo de revisión (correo solo si es extraordinaria; la
     * ordinaria solo va a la campana). Si nadie puede revisarla (proceso sin director ni reemplazos), avisa a
     * Administrativa (campana + correo obligatorio) para que asigne el director.
     */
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
                route('my-requisitions.show', $requisition), 'bi-exclamation-triangle', MailNotification::RequisitionWithoutApprover,
            ));

            return;
        }

        Notifier::send($approvers, new SystemNotice(
            $extraordinary ? 'Requisición extraordinaria por revisar' : 'Requisición por revisar',
            "{$employee?->fullName()} envió {$label}. Plazo de revisión: {$requisition->review_deadline_on?->format('d/m/Y')}.",
            route('requisition-reviews.show', $requisition), 'bi-inbox', $extraordinary ? MailNotification::RequisitionExtraordinarySubmitted : null,
        ));
    }

    /** Administrativa habilitó una extraordinaria: al empleado (solo campana). */
    public function extraordinaryEnabled(Requisition $requisition): void
    {
        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Requisición extraordinaria habilitada',
            "Ya puedes llenar y enviar {$this->label($requisition)}.",
            route('my-requisitions.show', $requisition), 'bi-lightning-charge',
        ));
    }

    /** Devuelta a borrador: al empleado (solo campana), con el comentario si lo hay (antes del corte es opcional). */
    public function reverted(Requisition $requisition, ?string $comment): void
    {
        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Requisición devuelta a borrador',
            "{$this->label($requisition)} volvió a borrador: corrígela y envíala de nuevo.".(filled($comment) ? " Motivo: {$comment}" : ''),
            route('my-requisitions.show', $requisition), 'bi-arrow-counterclockwise',
        ));
    }

    /**
     * Fin de la revisión (aprobada, ajustada, rechazada o aprobada por vencimiento): al empleado, con correo
     * (opcional en sus preferencias). Cualquier estado distinto de Rechazada o Aprobada con ajustes se informa como
     * aprobada; si fue por vencimiento del plazo, lo aclara. Incluye el motivo del revisor si lo hay.
     */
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
            route('my-requisitions.show', $requisition), $requisition->status === RequisitionStatus::Rejected ? 'bi-x-circle' : 'bi-check2-circle',
            MailNotification::RequisitionReviewResult,
        ));
    }

    /**
     * Entrega registrada: al empleado, con correo (obligatorio), para que confirme el recibido; le recuerda que una
     * entrega sin confirmar le impide hacer otra requisición.
     */
    public function delivered(Requisition $requisition, Delivery $delivery): void
    {
        Notifier::send([$this->employee($requisition)], new SystemNotice(
            'Entrega de tu requisición',
            "Administrativa despachó {$this->label($requisition)} el {$delivery->delivered_on->format('d/m/Y')}. Cuando la recibas, confirma el recibido: mientras no lo hagas no podrás hacer otra requisición.",
            route('my-requisitions.show', $requisition), 'bi-truck', MailNotification::RequisitionDelivered,
        ));
    }

    /**
     * Recibido confirmado: con novedad, a Administrativa (con correo); registrado por Administrativa, al empleado.
     * Los dos avisos son independientes: un recibido con novedad registrado por Administrativa envía ambos; uno
     * confirmado por el empleado sin novedad no envía ninguno.
     */
    public function received(Requisition $requisition, Delivery $delivery): void
    {
        if ($delivery->receipt_issue !== null) {
            Notifier::send($this->rules->managers(), new SystemNotice(
                'Recibido con novedad',
                "{$this->employee($requisition)?->fullName()} recibió {$this->label($requisition)} con novedad: {$delivery->receipt_issue}. {$delivery->receipt_observations}",
                route('my-requisitions.show', $requisition), 'bi-exclamation-triangle', MailNotification::RequisitionReceiptIssue,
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
     * Prórroga otorgada: a los aprobadores de las requisiciones cubiertas (solo campana).
     *
     * Toma los aprobadores de la PRIMERA requisición: se asume que todas las cubiertas comparten proceso revisor
     * (la prórroga es por período + proceso revisor, o de una sola requisición). $endsOn llega ya formateado (d/m/Y).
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
     * Ambos con correo (el de Administrativa es obligatorio). Quien llama asegura que se avise una sola vez por plazo.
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
                route('requisition-reviews.index'), 'bi-alarm', MailNotification::RequisitionReviewExpired,
            ));
        }

        Notifier::send($this->rules->managers(), new SystemNotice(
            'Requisiciones con la revisión vencida',
            'Venció el plazo de revisión de '.$requisitions->count().' requisición(es): '
                .$requisitions->map(fn (Requisition $requisition): string => $requisition->number())->implode(', ')
                .'. Da una prórroga o apruébalas tal como se pidieron.',
            route('supply-periods.requisitions'), 'bi-alarm', MailNotification::RequisitionsReviewExpiredSummary,
        ));
    }

    /** Siempre el usuario completo: la pantalla puede traer la relación con pocas columnas (sin email). */
    private function employee(Requisition $requisition): ?User
    {
        return User::query()->find($requisition->user_id);
    }

    /** Texto con que los avisos nombran la requisición (ej. "la requisición REQ-00012 de Papelería (NOV–DIC 2026)"). */
    private function label(Requisition $requisition): string
    {
        $requisition->loadMissing('period:id,name');

        return "la requisición {$requisition->number()} de {$requisition->category} ({$requisition->period?->name})";
    }
}
