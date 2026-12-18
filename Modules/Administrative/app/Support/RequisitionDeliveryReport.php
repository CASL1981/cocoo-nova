<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Support;

use App\Models\ServicePoint;
use App\Models\User;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Modules\Administrative\App\Enums\RequisitionDeliverySituation;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Reporte "Entregas de requisiciones por período" (Reportes → Administrativo, decisiones del 2026-11-23): una fila
 * por requisición del período; solo las solicitudes realizadas (quien no hizo requisición no aparece). Indica la
 * situación (RequisitionDeliverySituation), las cantidades, las entregas y el recibido; resalta las entregas sin
 * confirmar que llevan AdministrativeSettings::receipt_alert_business_days días hábiles o más (comparación ≥).
 *
 * Proceso y C.U. salen de la requisición (foto al crearla); el cargo es el actual del usuario.
 * El reporte se arma en memoria (no es una consulta paginada): la pantalla filtra, ordena y pagina el arreglo.
 *
 * @phpstan-type ReportRow array{
 *     key: string, user_id: int, employee: string, identification: string, position: string, process: string,
 *     service_point: string, category: string, requisition_id: int, number: string, type: string,
 *     requisition_status: string, requisition_status_class: string, situation: string, situation_label: string,
 *     situation_class: string, requested: int|null, approved: int|null, delivered: int|null, pending: int|null,
 *     not_delivered: int|null, deliveries: int, last_delivery: string, unconfirmed_since: string,
 *     unconfirmed_days: int|null, overdue: bool, received: string, received_by: string, issue: string
 * }
 */
final class RequisitionDeliveryReport
{
    public function __construct(
        private readonly BusinessDays $businessDays,
        private readonly AdministrativeSettings $settings,
    ) {}

    /**
     * Filas del reporte de un período: una por requisición (todas las categorías y estados), ordenadas por
     * empleado, categoría y número.
     *
     * @return list<ReportRow>
     */
    public function rows(Period $period): array
    {
        $requisitions = Requisition::query()->where('period_id', $period->id)
            ->with([
                'user:id,name,lastname,identification', 'user.employee:id,user_id,position_id', 'user.employee.position:id,name',
                'process:id,name', 'servicePoint:id,code,name',
                'items:id,requisition_id,requested_quantity,approved_quantity,delivered_quantity,not_delivered_quantity',
                'deliveries:id,requisition_id,delivered_on,received_at,received_by,received_on_behalf,receipt_issue',
                'deliveries.receiver:id,name,lastname',
            ])->orderBy('id')->get();

        $rows = [];

        foreach ($requisitions as $requisition) {
            $rows[] = $this->requisitionRow($requisition);
        }

        usort($rows, fn (array $a, array $b) => [$a['employee'], $a['category'], $a['number']] <=> [$b['employee'], $b['category'], $b['number']]);

        return $rows;
    }

    /** Días hábiles configurados para resaltar una entrega sin recibido. */
    public function alertDays(): int
    {
        return $this->settings->receipt_alert_business_days;
    }

    /**
     * Fila de una requisición. Las cantidades solo se informan cuando aplican a la etapa (null = "no aplica aún"):
     * - aprobado: suma de lo aprobado, solo si la requisición ya está aprobada.
     * - entregado, no entregado y pendiente (Σ remainingQuantity() de las líneas): solo con la gestión iniciada.
     * - Entrega sin confirmar: la más antigua (por fecha de entrega) sin recibido; sus días = días hábiles entre esa
     *   fecha y hoy (BusinessDays::between); overdue si llegan al umbral de alerta.
     * - Recibido y quién recibió: los de la última entrega confirmada; "(por el empleado)" si Administrativa
     *   registró el recibido en su nombre.
     * - Novedades: las distintas novedades de recibido de todas sus entregas, separadas por coma.
     *
     * @return ReportRow
     */
    private function requisitionRow(Requisition $requisition): array
    {
        $approvedStage = $requisition->status->isApproved();
        $managed = $requisition->status->isManaged();
        $items = $requisition->items;

        $approved = $approvedStage ? (int) $items->sum('approved_quantity') : null;
        $delivered = $managed ? (int) $items->sum('delivered_quantity') : null;
        $notDelivered = $managed ? (int) $items->sum('not_delivered_quantity') : null;
        $pending = $managed ? (int) $items->sum(fn (RequisitionItem $item) => $item->remainingQuantity()) : null;

        $deliveries = $requisition->deliveries->sortBy('delivered_on');
        $unconfirmed = $deliveries->first(fn (Delivery $delivery) => $delivery->received_at === null);
        $lastReceipt = $deliveries->filter(fn (Delivery $delivery) => $delivery->received_at !== null)->sortBy('received_at')->last();
        $unconfirmedDays = $unconfirmed !== null ? $this->businessDays->between($unconfirmed->delivered_on, CarbonImmutable::today()) : null;
        $situation = RequisitionDeliverySituation::for($requisition->status, $unconfirmed !== null);

        return [
            ...$this->employeeColumns($requisition->user, $requisition->process?->name, $requisition->servicePoint),
            'key' => 'req-'.$requisition->id,
            'category' => $requisition->category,
            'requisition_id' => $requisition->id,
            'number' => $requisition->number(),
            'type' => $requisition->type->label(),
            'requisition_status' => $requisition->status->label(),
            'requisition_status_class' => $requisition->status->badgeClass(),
            ...$this->situationColumns($situation),
            'requested' => (int) $items->sum('requested_quantity'),
            'approved' => $approved,
            'delivered' => $delivered,
            'pending' => $pending,
            'not_delivered' => $notDelivered,
            'deliveries' => $deliveries->count(),
            'last_delivery' => $deliveries->last()?->delivered_on?->format('d/m/Y') ?? '',
            'unconfirmed_since' => $unconfirmed?->delivered_on?->format('d/m/Y') ?? '',
            'unconfirmed_days' => $unconfirmedDays,
            'overdue' => $unconfirmedDays !== null && $unconfirmedDays >= $this->alertDays(),
            'received' => $lastReceipt?->received_at?->format('d/m/Y H:i') ?? '',
            'received_by' => $lastReceipt === null ? ''
                : trim(($lastReceipt->receiver?->fullName() ?? '').($lastReceipt->received_on_behalf ? ' (por el empleado)' : '')),
            'issue' => $deliveries->pluck('receipt_issue')->filter()->unique()->implode(', '),
        ];
    }

    /**
     * Columnas del empleado. Si el usuario ya no existe muestra "Usuario eliminado" y user_id 0.
     *
     * @return array{user_id: int, employee: string, identification: string, position: string, process: string, service_point: string}
     */
    private function employeeColumns(?User $user, ?string $process, ?ServicePoint $servicePoint): array
    {
        return [
            'user_id' => (int) $user?->id,
            'employee' => $user?->fullName() ?? 'Usuario eliminado',
            'identification' => (string) $user?->identification,
            'position' => (string) $user?->employee?->position?->name,
            'process' => (string) $process,
            'service_point' => $servicePoint === null ? '' : trim($servicePoint->code.' · '.$servicePoint->name),
        ];
    }

    /**
     * Columnas de la situación: valor (para filtrar y contar las tarjetas), etiqueta y clase de la insignia.
     *
     * @return array{situation: string, situation_label: string, situation_class: string}
     */
    private function situationColumns(RequisitionDeliverySituation $situation): array
    {
        return ['situation' => $situation->value, 'situation_label' => $situation->label(), 'situation_class' => $situation->badgeClass()];
    }
}
