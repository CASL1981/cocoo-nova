<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\PermissionCatalog;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Support\RequisitionReviewRules;

/**
 * Autorización de las requisiciones.
 *
 * - Mis requisiciones no usa permisos de Spatie: basta `can_request_supplies` (lo administra el Administrador).
 * - Administrativa usa la línea supply-periods: read consulta todas, process habilita extraordinarias, da
 *   prórrogas y aprueba por vencimiento, y reverse devuelve una enviada a borrador.
 * - La revisión del director no usa permiso: revisa quien sea aprobador del proceso revisor
 *   (RequisitionReviewRules), nunca su propia requisición.
 */
final class RequisitionPolicy
{
    /** Listado de todas las requisiciones (Administrativa). */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(PermissionCatalog::permissionName('supply-periods', 'read'));
    }

    public function view(User $actor, Requisition $requisition): bool
    {
        return $requisition->user_id === $actor->id || $this->viewAny($actor) || $this->rules()->isApprover($actor, $requisition);
    }

    /** Bandeja "Revisar requisiciones": director o reemplazo vigente de algún proceso. */
    public function reviewAny(User $actor): bool
    {
        return $this->rules()->reviewsAnyProcess($actor);
    }

    /** Aprobar, ajustar o rechazar: aprobador del proceso revisor, enviada y dentro del plazo. */
    public function review(User $actor, Requisition $requisition): bool
    {
        return $actor->status === UserStatus::Active && $requisition->awaitsReview() && $this->rules()->isApprover($actor, $requisition);
    }

    /** Dar prórrogas del plazo de revisión (Administrativa). */
    public function extendReview(User $actor): bool
    {
        return $actor->hasPermissionTo(PermissionCatalog::permissionName('supply-periods', 'process'));
    }

    /** Aprobar tal como se pidió una requisición con el plazo de revisión vencido (Administrativa). */
    public function approveOnExpiry(User $actor, Requisition $requisition): bool
    {
        return $this->extendReview($actor) && $requisition->reviewExpired();
    }

    /** El usuario puede hacer requisiciones (Mis requisiciones). */
    public function createOwn(User $actor): bool
    {
        return $actor->can_request_supplies && $actor->status === UserStatus::Active;
    }

    /** Editar líneas y enviar: el dueño, mientras la requisición sea editable. */
    public function update(User $actor, Requisition $requisition): bool
    {
        $requisition->loadMissing('period');

        return $requisition->user_id === $actor->id && $this->createOwn($actor) && $requisition->isEditable();
    }

    /** Devolver a borrador una requisición enviada de un período no cerrado. */
    public function revert(User $actor, Requisition $requisition): bool
    {
        $requisition->loadMissing('period');

        return $actor->hasPermissionTo(PermissionCatalog::permissionName('supply-periods', 'reverse'))
            && $requisition->status === RequisitionStatus::Submitted
            && ! (bool) $requisition->period?->isClosed();
    }

    /**
     * Gestión y entregas (paso 9): iniciar la gestión del período y la categoría, registrar entregas y el
     * recibido por el empleado. Decisión del 2026-11-20: el mismo permiso Procesar de Períodos y requisiciones.
     */
    public function manage(User $actor): bool
    {
        return $actor->hasPermissionTo(PermissionCatalog::permissionName('supply-periods', 'process'));
    }

    /** Registrar una entrega: requisición en gestión o entregada parcialmente. */
    public function deliver(User $actor, Requisition $requisition): bool
    {
        return $this->manage($actor)
            && in_array($requisition->status, [RequisitionStatus::InManagement, RequisitionStatus::PartiallyDelivered], true);
    }

    /** Confirmar el recibido de sus entregas: el dueño de la requisición, activo. */
    public function confirmReceipt(User $actor, Requisition $requisition): bool
    {
        return $requisition->user_id === $actor->id && $actor->status === UserStatus::Active;
    }

    /** Habilitar una requisición extraordinaria para un empleado. */
    public function enableExtraordinary(User $actor): bool
    {
        return $actor->hasPermissionTo(PermissionCatalog::permissionName('supply-periods', 'process'));
    }

    private function rules(): RequisitionReviewRules
    {
        return app(RequisitionReviewRules::class);
    }
}
