<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;

/**
 * Punto único de escritura del kardex: pantalla, importación de saldos iniciales y, más adelante,
 * la entrega de requisiciones (salida) y la recepción de órdenes de compra (entrada).
 *
 * Reglas (acordadas el 2026-11-17):
 * - Solo artículos de inventario propio y no eliminados.
 * - Orden cronológico: la fecha no puede ser anterior al último movimiento del artículo ni futura.
 * - El saldo nunca queda negativo. Se bloquea el artículo durante el registro (dos registros
 *   simultáneos no calculan el mismo saldo).
 * - Saldo inicial: uno por artículo y solo si no tiene movimientos.
 * - Salida: exige quién recibe (usuario). Ajuste: exige la observación.
 * - Los movimientos no se editan ni se eliminan: void() crea el movimiento contrario.
 *
 * Los errores se lanzan como ValidationException con la clave del campo (moved_on, quantity,
 * received_by, observations) para mostrarlos en el formulario o como "Fila N" en la importación.
 */
final class RegisterKardexMovement
{
    /**
     * Registra un movimiento manual o automático.
     *
     * @param  int  $quantity  Positiva; en ajustes, con signo (+ suma, − resta).
     */
    public function execute(
        Article $article,
        KardexMovementType $type,
        int $quantity,
        CarbonInterface|string $movedOn,
        ?string $observations = null,
        ?int $receivedBy = null,
        ?Model $source = null,
    ): KardexMovement {
        if ($type === KardexMovementType::Void) {
            throw new \InvalidArgumentException('Las anulaciones se registran con void().');
        }

        $signed = $this->signedQuantity($type, $quantity);

        if ($type === KardexMovementType::Exit && $receivedBy === null) {
            throw ValidationException::withMessages(['received_by' => 'Indica quién recibe la salida.']);
        }

        if ($type === KardexMovementType::Adjustment && blank($observations)) {
            throw ValidationException::withMessages(['observations' => 'Explica el motivo del ajuste.']);
        }

        return $this->store($article, $type, $signed, CarbonImmutable::parse($movedOn)->startOfDay(), $observations, $receivedBy, $source);
    }

    /**
     * Anula un movimiento con el movimiento contrario, fechado hoy. No se anula una anulación ni un
     * movimiento ya anulado.
     */
    public function void(KardexMovement $movement, ?string $observations = null): KardexMovement
    {
        if ($movement->type === KardexMovementType::Void) {
            throw ValidationException::withMessages(['movement' => 'Una anulación no se puede anular.']);
        }

        if ($movement->voidingMovement()->exists()) {
            throw ValidationException::withMessages(['movement' => 'Este movimiento ya está anulado.']);
        }

        $article = Article::query()->findOrFail($movement->article_id);
        $text = trim('Anula el movimiento del '.$movement->moved_on->format('d/m/Y').'. '.($observations ?? ''));

        return $this->store($article, KardexMovementType::Void, -$movement->quantity, CarbonImmutable::today(), $text, null, null, $movement);
    }

    private function signedQuantity(KardexMovementType $type, int $quantity): int
    {
        if ($type === KardexMovementType::Adjustment) {
            return $quantity !== 0 ? $quantity
                : throw ValidationException::withMessages(['quantity' => 'El ajuste no puede ser cero.']);
        }

        $minimum = $type === KardexMovementType::Opening ? 0 : 1;
        if ($quantity < $minimum) {
            throw ValidationException::withMessages(['quantity' => $minimum === 0
                ? 'El saldo inicial no puede ser negativo.' : 'La cantidad debe ser mayor que cero.']);
        }

        return $type === KardexMovementType::Exit ? -$quantity : $quantity;
    }

    private function store(
        Article $article,
        KardexMovementType $type,
        int $signed,
        CarbonImmutable $movedOn,
        ?string $observations,
        ?int $receivedBy,
        ?Model $source,
        ?KardexMovement $voided = null,
    ): KardexMovement {
        return DB::transaction(function () use ($article, $type, $signed, $movedOn, $observations, $receivedBy, $source, $voided): KardexMovement {
            /** @var Article $locked */
            $locked = Article::query()->lockForUpdate()->findOrFail($article->id);

            if (! $locked->is_stocked) {
                throw ValidationException::withMessages(['article' => 'El artículo no es de inventario propio: no lleva kardex.']);
            }

            $last = $locked->kardexMovements()->orderByDesc('moved_on')->orderByDesc('id')->first();

            if ($type === KardexMovementType::Opening && $last !== null) {
                throw ValidationException::withMessages(['quantity' => 'El artículo ya tiene movimientos: el saldo inicial solo se registra una vez, al empezar.']);
            }

            if ($movedOn->isFuture()) {
                throw ValidationException::withMessages(['moved_on' => 'La fecha no puede ser futura.']);
            }

            if ($last !== null && $movedOn->lessThan($last->moved_on)) {
                throw ValidationException::withMessages(['moved_on' => 'La fecha no puede ser anterior al último movimiento ('.$last->moved_on->format('d/m/Y').').']);
            }

            $balance = $locked->stock_quantity + $signed;
            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => "No hay saldo suficiente: el saldo actual es {$locked->stock_quantity}."]);
            }

            $movement = KardexMovement::query()->create([
                'article_id' => $locked->id,
                'moved_on' => $movedOn->toDateString(),
                'type' => $type,
                'quantity' => $signed,
                'balance' => $balance,
                'observations' => filled($observations) ? trim((string) $observations) : null,
                'received_by' => $receivedBy,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'voided_movement_id' => $voided?->id,
            ]);

            $locked->stock_quantity = $balance;
            $locked->save();
            $article->stock_quantity = $balance;

            return $movement;
        });
    }
}
