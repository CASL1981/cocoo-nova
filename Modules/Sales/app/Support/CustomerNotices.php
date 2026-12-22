<?php

declare(strict_types=1);

namespace Modules\Sales\App\Support;

use App\Enums\MailNotification;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\Notifier;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Avisos del formato de clientes (campana y correo según Mi cuenta → Notificaciones). Se llaman después de guardar:
 * - pending(): la versión llegó a una etapa → quienes deben actuar en ella (verificadores, oficial de cumplimiento,
 *   aprobadores o, en la aprobación física, quienes procesan clientes), menos quien hizo la acción.
 * - result(): aprobada o rechazada → quien la envió a verificación (si no es quien hizo la acción).
 */
final class CustomerNotices
{
    public function __construct(private readonly CustomerApprovalRules $rules) {}

    public function pending(CustomerVersion $version): void
    {
        $step = match ($version->status) {
            CustomerVersionStatus::Verification => 'espera la verificación de la información',
            CustomerVersionStatus::Compliance => 'es PEP y espera la verificación del oficial de cumplimiento',
            CustomerVersionStatus::Approval => 'espera la aprobación ('.$this->rules->approverFor($version)->label().')',
            default => null,
        };

        if ($step === null) {
            return;
        }

        $users = User::query()->whereKey($this->rules->actorIdsFor($version))->whereKeyNot((int) auth()->id())->get();

        Notifier::send($users, new SystemNotice(
            'Formato de cliente por revisar',
            "El formato de {$version->name} (versión {$version->number}) {$step}.",
            route('customers.show', $version->customer_id), 'bi-person-check', MailNotification::CustomerFormPending,
        ));
    }

    public function result(CustomerVersion $version): void
    {
        if ($version->submitted_by === null || $version->submitted_by === auth()->id()) {
            return;
        }

        $message = $version->status === CustomerVersionStatus::Approved
            ? "El formato de {$version->name} (versión {$version->number}) fue aprobado."
            : "El formato de {$version->name} (versión {$version->number}) fue rechazado. Motivo: {$version->rejection_reason}";

        Notifier::send(User::query()->whereKey($version->submitted_by)->get(), new SystemNotice(
            $version->status === CustomerVersionStatus::Approved ? 'Formato de cliente aprobado' : 'Formato de cliente rechazado',
            $message, route('customers.show', $version->customer_id),
            $version->status === CustomerVersionStatus::Approved ? 'bi-check2-circle' : 'bi-x-circle', MailNotification::CustomerFormResult,
        ));
    }
}
