<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Support\RequisitionConsumption;

/**
 * Punto único de escritura de las líneas de una requisición (agregar, editar, quitar y copiar la anterior).
 *
 * Reglas: la requisición debe ser editable; el artículo debe estar activo y ser de la categoría de la
 * requisición; un artículo aparece una sola vez; la cantidad no supera el tope del artículo, que es
 * mensual y se multiplica por los meses del período. La línea que supera el consumo histórico del empleado exige
 * observación (paso 11, RequisitionConsumption); al empleado no se le muestra el promedio.
 */
final class ManageRequisitionLines
{
    /**
     * Mensaje para la línea que supera el consumo habitual (se asocia al campo `observations`). No menciona el promedio
     * a propósito: el empleado no lo ve.
     */
    public const CONSUMPTION_MESSAGE = 'Esta cantidad supera tu consumo habitual: escribe en Observación por qué la necesitas.';

    public function __construct(private readonly RequisitionConsumption $consumption) {}

    /**
     * Agrega o edita una línea de la requisición.
     *
     * @param  array{article_id: int, requested_quantity: int, observations?: ?string}  $data
     * @param  Requisition  $requisition  requisición en Borrador y dentro del plazo
     * @param  ?RequisitionItem  $item  línea a editar; null = agregar una nueva
     * @return RequisitionItem la línea guardada
     *
     * @throws ValidationException si la requisición no es editable, el artículo no existe, está inactivo, es de otra
     *                             categoría o ya está en la requisición, la cantidad es menor que 1 o supera el tope del
     *                             período, o supera el consumo habitual sin observación
     */
    public function save(Requisition $requisition, array $data, ?RequisitionItem $item = null): RequisitionItem
    {
        $this->ensureEditable($requisition);

        $article = Article::query()->find($data['article_id']);

        // Un artículo inactivo se acepta solo si es el que ya tenía la línea editada (se inactivó después de pedirlo).
        if ($article === null || ($item?->article_id !== $article->id && $article->status !== Status::Active)) {
            throw ValidationException::withMessages(['article_id' => 'El artículo no existe o está inactivo.']);
        }

        if ($article->category !== $requisition->category) {
            throw ValidationException::withMessages(['article_id' => "El artículo no es de la categoría {$requisition->category}."]);
        }

        $repeated = $requisition->items()->where('article_id', $article->id)->when($item, fn ($query) => $query->whereKeyNot($item->id))->exists();
        if ($repeated) {
            throw ValidationException::withMessages(['article_id' => 'El artículo ya está en la requisición: edita su cantidad.']);
        }

        $quantity = (int) $data['requested_quantity'];
        // Tope del período = tope mensual × meses (null = sin tope). Ver maxQuantity().
        $max = self::maxQuantity($article, $requisition);

        if ($quantity < 1) {
            throw ValidationException::withMessages(['requested_quantity' => 'La cantidad debe ser mayor que cero.']);
        }

        if ($max !== null && $quantity > $max) {
            throw ValidationException::withMessages(['requested_quantity' => "Puedes pedir máximo {$max} en este período ({$article->max_request_quantity} por mes)."]);
        }

        // Observación vacía o con solo espacios se guarda como null.
        $observations = filled($data['observations'] ?? null) ? trim((string) $data['observations']) : null;

        // Alerta de consumo (paso 11): si lo pedido supera lo esperado según el historial del empleado
        // (promedio mensual × meses del período × (1 + tolerancia %)), la observación es obligatoria.
        // checkLine() devuelve null cuando no hay historial suficiente para comparar o la cantidad está dentro de lo esperado.
        if ($observations === null && $this->consumption->checkLine($requisition, $article->id, $quantity)?->isOver()) {
            throw ValidationException::withMessages(['observations' => self::CONSUMPTION_MESSAGE]);
        }

        $item ??= new RequisitionItem(['requisition_id' => $requisition->id]);
        $item->fill([
            'article_id' => $article->id,
            'requested_quantity' => $quantity,
            'observations' => $observations,
        ])->save();

        return $item;
    }

    /**
     * Quita una línea de la requisición (borrado definitivo: las líneas no usan SoftDeletes). Si la línea no
     * pertenece a la requisición responde 404 (abort_unless).
     *
     * @throws ValidationException si la requisición ya no es editable
     */
    public function remove(Requisition $requisition, RequisitionItem $item): void
    {
        $this->ensureEditable($requisition);
        abort_unless($item->requisition_id === $requisition->id, 404);

        $item->delete();
    }

    /**
     * Copia las líneas de la requisición anterior del empleado en la misma categoría: omite los artículos
     * inactivos, eliminados, de otra categoría o ya agregados y ajusta la cantidad al tope del período
     * (cantidad copiada = mínimo entre lo pedido antes y el tope actual; ej. pidió 12 y el tope es 10 → 10).
     * La alerta de consumo no se revisa aquí: RequisitionWorkflow::submit la exige antes de enviar.
     *
     * @return int líneas copiadas
     *
     * @throws ValidationException si la requisición no es editable o el empleado no tiene una anterior en la categoría
     */
    public function copyPrevious(Requisition $requisition): int
    {
        $this->ensureEditable($requisition);

        // "Anterior" = la de mayor id del mismo empleado y categoría que tenga líneas (cualquier estado y tipo).
        $previous = Requisition::query()
            ->where('user_id', $requisition->user_id)
            ->where('category', $requisition->category)
            ->whereKeyNot($requisition->id)
            ->whereHas('items')
            ->latest('id')
            ->first();

        if ($previous === null) {
            throw ValidationException::withMessages(['copy' => "No tienes una requisición anterior de {$requisition->category}."]);
        }

        $existing = $requisition->items()->pluck('article_id')->all();
        $copied = 0;

        DB::transaction(function () use ($previous, $requisition, $existing, &$copied): void {
            $lines = $previous->items()->with('article')->get();

            foreach ($lines as $line) {
                $article = $line->article;

                if ($article === null || $article->trashed() || $article->status !== Status::Active
                    || $article->category !== $requisition->category || in_array($article->id, $existing, true)) {
                    continue;
                }

                $max = self::maxQuantity($article, $requisition);
                $requisition->items()->create([
                    'article_id' => $article->id,
                    'requested_quantity' => $max === null ? $line->requested_quantity : min($line->requested_quantity, $max),
                    'observations' => $line->observations,
                ]);
                $copied++;
            }
        });

        return $copied;
    }

    /**
     * Tope del artículo en el período de la requisición.
     *
     * Tope = tope mensual del artículo (`max_request_quantity`) × meses del período (ej. 5 por mes × 2 meses = 10).
     * Si la requisición no tiene período cargado se toma 1 mes como mínimo.
     *
     * @return ?int cantidad máxima, o null si el artículo no tiene tope
     */
    public static function maxQuantity(Article $article, Requisition $requisition): ?int
    {
        $requisition->loadMissing('period');

        return $article->max_request_quantity === null ? null : $article->max_request_quantity * max(1, (int) $requisition->period?->months);
    }

    /**
     * Exige que la requisición sea editable (Borrador y, si es ordinaria, antes del corte; ver Requisition::isEditable).
     * El mensaje distingue un Borrador vencido por el corte de una requisición que ya cambió de estado.
     *
     * @throws ValidationException si no es editable
     */
    private function ensureEditable(Requisition $requisition): void
    {
        $requisition->loadMissing('period');

        if (! $requisition->isEditable()) {
            $message = $requisition->status === RequisitionStatus::Draft
                ? 'Ya pasó la fecha de corte: la requisición no se puede modificar.'
                : 'La requisición ya no está en borrador.';

            throw ValidationException::withMessages(['requisition' => $message]);
        }
    }
}
