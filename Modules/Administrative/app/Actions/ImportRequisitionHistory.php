<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Enums\RequisitionItemDeliveryStatus;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;

/**
 * Carga el historial de consumo del sistema anterior como requisiciones iniciales Cerradas (paso 11, decisiones del
 * 2026-11-24): sin tablas nuevas, para que las alertas de consumo cuenten desde el primer período de la aplicación.
 *
 * Reglas:
 * - Entrada: filas de la consulta doc/consulta-historial-requisiciones.sql (hoja admin_requisition_history de
 *   DB.xlsx), una por requisición anterior y artículo.
 * - Empleado por correo (las cuentas anteriores eran por sede o área con el mismo correo); período por su fecha de
 *   inicio; artículo por `legacy_ids`. Lo que no casa se omite y se informa (por ejemplo, una sede sin usuario: al
 *   crearlo con ese correo basta con volver a correr la carga).
 * - Lo registrado en el detalle anterior queda como pedido, aprobado y entregado (el sistema anterior no separaba
 *   cantidades). Las líneas repetidas del mismo artículo se suman.
 * - La primera requisición de un empleado, período y categoría es la ordinaria; las demás, extraordinarias.
 * - Idempotente por `legacy_order_id`: una requisición ya cargada no se repite ni se modifica.
 */
final class ImportRequisitionHistory
{
    /**
     * Estados del sistema anterior traducidos para el comentario del historial. Un estado que no esté aquí se escribe
     * tal cual, en minúscula.
     */
    private const LEGACY_STATUS = ['RECIBIDO' => 'recibida', 'DESPACHO' => 'despachada', 'COMPRANDO' => 'en compra', 'APROBACION' => 'en aprobación'];

    /**
     * Carga las requisiciones del sistema anterior en una sola transacción.
     *
     * Columnas que usa de cada fila: legacy_order_id, requested_at, requester_email, period_starts_on (Y-m-d),
     * article_legacy_id, article_name, quantity, category, approver_email, approved_on, received_on, received_by,
     * legacy_status, rating y observations.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array{created: int, existing: int, warnings: list<string>} creadas, ya cargadas antes (se omiten) y avisos
     *                                                                    de lo que no se pudo cargar
     */
    public function execute(iterable $rows): array
    {
        // Agrupa las filas por requisición anterior (legacy_order_id); las filas sin id válido se descartan.
        $orders = [];

        foreach ($rows as $row) {
            $id = (int) $this->value($row, 'legacy_order_id');

            if ($id > 0) {
                $orders[$id][] = $row;
            }
        }

        // Por fecha de pedido: la primera de cada empleado, período y categoría es la ordinaria. La comparación es de
        // texto (strcmp): solo ordena bien si las fechas vienen en formato ISO (Y-m-d H:i:s), como las exporta MySQL.
        uasort($orders, fn (array $a, array $b) => strcmp((string) $this->value($a[0], 'requested_at'), (string) $this->value($b[0], 'requested_at')));

        // Índices en memoria: usuarios por correo en minúscula, períodos por fecha de inicio e id anterior → artículo
        // (un artículo puede tener varios ids anteriores en legacy_ids, por los repetidos depurados).
        $users = User::query()->get(['id', 'email', 'process_id', 'service_point_id'])->keyBy(fn (User $user) => mb_strtolower(trim((string) $user->email)));
        $periods = Period::query()->get(['id', 'starts_on', 'name'])->keyBy(fn (Period $period) => $period->starts_on->toDateString());
        $articles = [];

        foreach (Article::query()->whereNotNull('legacy_ids')->get(['id', 'legacy_ids']) as $article) {
            foreach ((array) $article->legacy_ids as $legacyId) {
                $articles[(int) $legacyId] = $article->id;
            }
        }

        // Ya cargadas (incluidas las eliminadas): se omiten para que la carga sea idempotente.
        $loaded = Requisition::query()->withTrashed()->whereIn('legacy_order_id', array_keys($orders))->pluck('legacy_order_id')->flip();
        $missingUsers = [];
        $missingArticles = [];
        $warnings = [];
        $created = 0;

        DB::transaction(function () use ($orders, $users, $periods, $articles, $loaded, &$missingUsers, &$missingArticles, &$warnings, &$created): void {
            foreach ($orders as $legacyId => $lines) {
                if ($loaded->has($legacyId)) {
                    continue;
                }

                $first = $lines[0];
                $email = mb_strtolower(trim((string) $this->value($first, 'requester_email')));
                $user = $users->get($email);

                if ($user === null) {
                    $missingUsers[$email] = ($missingUsers[$email] ?? 0) + 1;

                    continue;
                }

                $period = $periods->get((string) $this->value($first, 'period_starts_on'));

                if ($period === null) {
                    $warnings[] = "Requisición anterior {$legacyId}: no existe el período que inicia el {$this->value($first, 'period_starts_on')}.";

                    continue;
                }

                $quantities = [];

                foreach ($lines as $line) {
                    $articleId = $articles[(int) $this->value($line, 'article_legacy_id')] ?? null;

                    if ($articleId === null) {
                        $missingArticles[$this->value($line, 'article_legacy_id').' '.$this->value($line, 'article_name')] = true;

                        continue;
                    }

                    // Las líneas repetidas del mismo artículo (o de dos ids anteriores del mismo artículo) se suman.
                    $quantities[$articleId] = ($quantities[$articleId] ?? 0) + (int) $this->value($line, 'quantity');
                }

                // Se descartan los artículos con total 0 o negativo.
                $quantities = array_filter($quantities, fn (int $quantity) => $quantity > 0);

                if ($quantities === []) {
                    $warnings[] = "Requisición anterior {$legacyId}: ninguna línea tiene un artículo de la aplicación.";

                    continue;
                }

                $this->create($legacyId, $first, $user, $period, $quantities, $users);
                $created++;
            }
        });

        foreach ($missingUsers as $email => $count) {
            $warnings[] = "{$email}: {$count} requisición(es) omitida(s), no hay un usuario con ese correo.";
        }

        foreach (array_keys($missingArticles) as $article) {
            $warnings[] = "Artículo anterior {$article}: no está en legacy_ids de ningún artículo; sus líneas se omitieron.";
        }

        return ['created' => $created, 'existing' => $loaded->count(), 'warnings' => $warnings];
    }

    /**
     * Crea una requisición Cerrada con sus líneas (pedido = aprobado = entregado, estado de entrega Entregado) y su
     * registro "Importada" en el historial. Proceso y sede se toman del usuario actual (las cuentas anteriores eran por
     * sede o área). La fecha de creación es la del pedido anterior; el revisor es el usuario con el correo del
     * aprobador, si existe.
     *
     * Tipo: Ordinaria si el empleado aún no tiene la ordinaria de ese período y categoría; si ya la tiene,
     * Extraordinaria con la justificación "Pedido adicional del sistema anterior.".
     *
     * @param  array<string, mixed>  $row  primera fila de la requisición anterior (datos del encabezado)
     * @param  array<int, int>  $quantities  artículo => cantidad
     * @param  Collection<string, User>  $users
     */
    private function create(int $legacyId, array $row, User $user, Period $period, array $quantities, $users): void
    {
        $category = (string) $this->value($row, 'category');
        $requestedAt = CarbonImmutable::parse((string) $this->value($row, 'requested_at'));
        $approvedOn = $this->date($this->value($row, 'approved_on'));
        $ordinaryTaken = Requisition::query()->where('period_id', $period->id)->where('user_id', $user->id)
            ->where('category', $category)->where('type', RequisitionType::Ordinary)->exists();

        $requisition = new Requisition([
            'period_id' => $period->id,
            'user_id' => $user->id,
            'category' => $category,
            'process_id' => $user->process_id,
            'service_point_id' => $user->service_point_id,
            'type' => $ordinaryTaken ? RequisitionType::Extraordinary : RequisitionType::Ordinary,
            'justification' => $ordinaryTaken ? 'Pedido adicional del sistema anterior.' : null,
            'status' => RequisitionStatus::Closed,
            'submitted_at' => $requestedAt,
            'reviewed_by' => $users->get(mb_strtolower(trim((string) $this->value($row, 'approver_email'))))?->id,
            'reviewed_at' => $approvedOn,
            'legacy_order_id' => $legacyId,
        ]);
        $requisition->setCreatedAt($requestedAt);
        $requisition->save();

        foreach ($quantities as $articleId => $quantity) {
            $requisition->items()->create([
                'article_id' => $articleId,
                'requested_quantity' => $quantity,
                'approved_quantity' => $quantity,
                'delivered_quantity' => $quantity,
                'delivery_status' => RequisitionItemDeliveryStatus::Delivered,
            ]);
        }

        $requisition->logs()->create(['action' => RequisitionLogAction::Imported, 'comment' => $this->comment($legacyId, $row, $requestedAt, $approvedOn)]);
    }

    /**
     * Comentario del historial con los datos del sistema anterior que no tienen columna propia. Ej.: "Requisición 812
     * del sistema anterior, recibida. Pedida el 05/10/2026 09:30. Aprobada el 06/10/2026. Recibida el 20/10/2026 por
     * JUAN. Calificación: 5."
     *
     * @param  array<string, mixed>  $row
     */
    private function comment(int $legacyId, array $row, CarbonImmutable $requestedAt, ?CarbonImmutable $approvedOn): string
    {
        $status = (string) $this->value($row, 'legacy_status');
        $receivedOn = $this->date($this->value($row, 'received_on'));
        $parts = ["Requisición {$legacyId} del sistema anterior, ".(self::LEGACY_STATUS[$status] ?? mb_strtolower($status)).'.', 'Pedida el '.$requestedAt->format('d/m/Y H:i').'.'];

        if ($approvedOn !== null) {
            $parts[] = 'Aprobada el '.$approvedOn->format('d/m/Y').'.';
        }

        if ($receivedOn !== null) {
            $receivedBy = $this->value($row, 'received_by');
            $parts[] = 'Recibida el '.$receivedOn->format('d/m/Y').(filled($receivedBy) ? " por {$receivedBy}" : '').'.';
        }

        if (filled($this->value($row, 'rating'))) {
            $parts[] = 'Calificación: '.$this->value($row, 'rating').'.';
        }

        if (filled($this->value($row, 'observations'))) {
            $parts[] = 'Observación: '.trim((string) $this->value($row, 'observations'));
        }

        return implode(' ', $parts);
    }

    /**
     * Valor de una columna; vacío y "NULL" (texto de la exportación) quedan en null.
     *
     * @param  array<string, mixed>  $row
     */
    private function value(array $row, string $column): mixed
    {
        $value = $row[$column] ?? null;

        return is_string($value) && (trim($value) === '' || mb_strtoupper(trim($value)) === 'NULL') ? null : $value;
    }

    /** Fecha al inicio del día, o null si el valor está vacío. */
    private function date(mixed $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse((string) $value)->startOfDay() : null;
    }
}
