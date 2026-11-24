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

/**
 * Punto único de escritura de las líneas de una requisición (agregar, editar, quitar y copiar la anterior).
 *
 * Reglas: la requisición debe ser editable; el artículo debe estar activo y ser de la categoría de la
 * requisición; un artículo aparece una sola vez; la cantidad no supera el tope del artículo, que es
 * mensual y se multiplica por los meses del período.
 */
final class ManageRequisitionLines
{
    /**
     * @param  array{article_id: int, requested_quantity: int, observations?: ?string}  $data
     */
    public function save(Requisition $requisition, array $data, ?RequisitionItem $item = null): RequisitionItem
    {
        $this->ensureEditable($requisition);

        $article = Article::query()->find($data['article_id']);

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
        $max = self::maxQuantity($article, $requisition);

        if ($quantity < 1) {
            throw ValidationException::withMessages(['requested_quantity' => 'La cantidad debe ser mayor que cero.']);
        }

        if ($max !== null && $quantity > $max) {
            throw ValidationException::withMessages(['requested_quantity' => "Puedes pedir máximo {$max} en este período ({$article->max_request_quantity} por mes)."]);
        }

        $item ??= new RequisitionItem(['requisition_id' => $requisition->id]);
        $item->fill([
            'article_id' => $article->id,
            'requested_quantity' => $quantity,
            'observations' => filled($data['observations'] ?? null) ? trim((string) $data['observations']) : null,
        ])->save();

        return $item;
    }

    public function remove(Requisition $requisition, RequisitionItem $item): void
    {
        $this->ensureEditable($requisition);
        abort_unless($item->requisition_id === $requisition->id, 404);

        $item->delete();
    }

    /**
     * Copia las líneas de la requisición anterior del empleado en la misma categoría: omite los artículos
     * inactivos o ya agregados y ajusta la cantidad al tope del período.
     *
     * @return int líneas copiadas
     */
    public function copyPrevious(Requisition $requisition): int
    {
        $this->ensureEditable($requisition);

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

    /** Tope del artículo en el período de la requisición (mensual × meses), o null si no tiene tope. */
    public static function maxQuantity(Article $article, Requisition $requisition): ?int
    {
        $requisition->loadMissing('period');

        return $article->max_request_quantity === null ? null : $article->max_request_quantity * max(1, (int) $requisition->period?->months);
    }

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
