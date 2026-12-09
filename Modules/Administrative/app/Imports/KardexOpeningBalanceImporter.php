<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Imports;

use App\Contracts\RowImporter;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Actions\RegisterKardexMovement;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Carga de saldos iniciales del kardex (Administrativo → Kardex). Solo crea: una fila por artículo de
 * inventario propio que aún no tenga movimientos. La fecha acepta celda de fecha de Excel, Y-m-d o d/m/Y.
 */
final class KardexOpeningBalanceImporter implements RowImporter
{
    /** @var array<string, true> Códigos ya vistos en el archivo (un saldo inicial por artículo). */
    private array $seen = [];

    /** La Action se instancia por defecto para poder crear el importador sin contenedor. */
    public function __construct(private readonly RegisterKardexMovement $register = new RegisterKardexMovement) {}

    /** Modelo que crea la importación (un movimiento de saldo inicial por fila). */
    public function modelClass(): string
    {
        return KardexMovement::class;
    }

    /** Columnas de la plantilla: campo => encabezado visible. */
    public function columns(): array
    {
        return [
            'article_code' => 'Código del artículo',
            'quantity' => 'Saldo inicial',
            'moved_on' => 'Fecha',
            'observations' => 'Observación',
        ];
    }

    /** Sin clave: la importación solo crea (los movimientos del kardex nunca se actualizan). */
    public function key(): ?string
    {
        return null;
    }

    /**
     * Reglas por fila:
     * - article_code: artículo existente con inventario propio, sin movimientos previos (el saldo inicial se registra
     *   una sola vez) y no repetido en el mismo archivo ($seen recuerda los códigos ya leídos).
     * - quantity: entero entre 0 y 10.000.000 (un saldo inicial en 0 es válido).
     * - moved_on: fecha Y-m-d (ya convertida en prepare()) no futura.
     */
    public function rules(): array
    {
        return [
            'article_code' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $article = Article::query()->where('code', $value)->first();

                if ($article === null || ! $article->is_stocked) {
                    $fail('El artículo no existe o no es de inventario propio.');
                } elseif ($article->kardexMovements()->exists()) {
                    $fail('El artículo ya tiene movimientos: su saldo inicial ya se registró.');
                } elseif (isset($this->seen[(string) $value])) {
                    $fail('El artículo está repetido en el archivo.');
                }

                $this->seen[(string) $value] = true;
            }],
            'quantity' => ['required', 'integer', 'min:0', 'max:10000000'],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'observations' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Normaliza la fila: código en mayúscula y fecha a Y-m-d. Un número entero se interpreta como serie de fecha de
     * Excel (ej. 46023 → 2026-01-01); un texto d/m/Y válido se reordena; cualquier otro valor (incluido Y-m-d) se deja
     * igual para que la validación lo acepte o informe la fila.
     */
    public function prepare(array $row): array
    {
        if (is_string($row['article_code'] ?? null)) {
            $row['article_code'] = mb_strtoupper($row['article_code']);
        }

        $value = is_scalar($row['moved_on'] ?? null) ? trim((string) $row['moved_on']) : '';

        try {
            if ($value !== '' && ctype_digit($value)) {
                $row['moved_on'] = CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((int) $value))->format('Y-m-d');
            } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $parts) === 1
                && checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3])) {
                $row['moved_on'] = sprintf('%04d-%02d-%02d', $parts[3], $parts[2], $parts[1]);
            }
        } catch (Throwable) {
            // Se conserva el valor original: la validación informa la fila.
        }

        return $row;
    }

    /**
     * Registra el saldo inicial con RegisterKardexMovement (punto único del kardex: bloquea el artículo y recalcula
     * su saldo). Sin observación en el archivo se usa "Saldo inicial".
     */
    public function save(array $data, ?Model $existing): void
    {
        $article = Article::query()->where('code', $data['article_code'])->firstOrFail();

        $this->register->execute(
            $article,
            KardexMovementType::Opening,
            (int) $data['quantity'],
            (string) $data['moved_on'],
            $data['observations'] ?? 'Saldo inicial',
        );
    }
}
