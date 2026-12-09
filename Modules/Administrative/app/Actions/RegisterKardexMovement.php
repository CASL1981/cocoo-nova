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
     * Registra un movimiento manual o automático (saldo inicial, entrada, salida o ajuste).
     *
     * @param  int  $quantity  Positiva; en ajustes, con signo (+ suma, − resta). El saldo inicial admite 0.
     * @param  CarbonInterface|string  $movedOn  fecha del movimiento (se toma solo el día; no puede ser futura)
     * @param  ?string  $observations  obligatoria en ajustes
     * @param  ?int  $receivedBy  id del usuario que recibe; obligatorio en salidas
     * @param  ?Model  $source  documento que origina el movimiento (entrega de requisición, recepción de OC); null = manual
     * @return KardexMovement el movimiento creado, con el saldo resultante en `balance`
     *
     * @throws \InvalidArgumentException si se intenta registrar una anulación (se usa void())
     * @throws ValidationException si falta quién recibe o la observación, la cantidad no es válida, o falla una regla de
     *                             store() (artículo sin kardex, saldo inicial repetido, fecha futura o anterior al último
     *                             movimiento, saldo negativo)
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
     *
     * Cantidad de la anulación = la del movimiento con el signo cambiado (ej. salida −3 → anulación +3), así el saldo
     * vuelve a como estaba sin borrar la historia. La anulación queda enlazada al original en `voided_movement_id`.
     *
     * @param  ?string  $observations  texto opcional que se agrega después de "Anula el movimiento del dd/mm/aaaa."
     * @return KardexMovement el movimiento de anulación
     *
     * @throws ValidationException si el movimiento es una anulación, ya fue anulado o la anulación dejaría el saldo
     *                             negativo (ej. anular una entrada cuyas unidades ya salieron)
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

    /**
     * Convierte la cantidad digitada en la cantidad con signo que se guarda: las salidas restan (−), las entradas y el
     * saldo inicial suman (+) y el ajuste conserva el signo digitado. Mínimos: saldo inicial ≥ 0, entrada y salida ≥ 1,
     * ajuste ≠ 0.
     *
     * @throws ValidationException si la cantidad no cumple el mínimo de su tipo
     */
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

    /**
     * Valida las reglas comunes y guarda el movimiento con el saldo resultante, dentro de una transacción con el
     * artículo bloqueado (lockForUpdate) para que dos registros simultáneos no partan del mismo saldo.
     *
     * Saldo nuevo = saldo actual del artículo + cantidad con signo (ej. saldo 10 y salida −4 → 6). Ese valor se guarda
     * en el movimiento (`balance`) y en `administrative_articles.stock_quantity`.
     *
     * @param  int  $signed  cantidad con signo (ver signedQuantity())
     * @param  ?KardexMovement  $voided  movimiento que se anula (solo en anulaciones)
     *
     * @throws ValidationException si el artículo no lleva kardex, el saldo inicial no es el primer movimiento, la fecha
     *                             es futura o anterior al último movimiento, o el saldo quedaría negativo
     */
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

            // Último movimiento por fecha y, en la misma fecha, por orden de registro.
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
            // Se actualiza también la instancia recibida para que quien llamó vea el saldo nuevo sin recargarla.
            $article->stock_quantity = $balance;

            return $movement;
        });
    }
}
