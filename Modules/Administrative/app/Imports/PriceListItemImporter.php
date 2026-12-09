<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Imports;

use App\Contracts\RowImporter;
use App\Support\VatRates;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Administrative\App\Actions\SavePriceListItem;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Importación de precios a la lista abierta (plantilla propia): article_code (ART-…), unit_price
 * (antes de IVA) y vat_rate (una tarifa vigente de la característica "Tarifas de IVA"). La marca es la
 * del artículo. Si el artículo ya está en la lista se actualiza su precio; si no, se agrega. Un
 * artículo no puede repetirse en el archivo.
 */
final class PriceListItemImporter implements RowImporter
{
    /** @var array<string, true> Códigos ya vistos en el archivo. */
    private array $seen = [];

    /**
     * @param  PriceList  $list  Lista abierta en pantalla que recibe los precios (debe estar activa: lo valida SavePriceListItem).
     * @param  SavePriceListItem  $saveItem  Action de escritura; instanciada por defecto para crear el importador sin contenedor.
     */
    public function __construct(
        private readonly PriceList $list,
        private readonly SavePriceListItem $saveItem = new SavePriceListItem,
    ) {}

    /** Modelo de las filas importadas. */
    public function modelClass(): string
    {
        return PriceListItem::class;
    }

    /** Columnas de la plantilla: campo => encabezado visible. */
    public function columns(): array
    {
        return [
            'article_code' => 'Código del artículo',
            'unit_price' => 'Valor unitario antes de IVA',
            'vat_rate' => 'IVA (%)',
        ];
    }

    /**
     * Sin clave genérica: el precio existente se busca en save() por lista + artículo (la clave real es compuesta
     * y ImportRows solo admite una columna).
     */
    public function key(): ?string
    {
        return null;
    }

    /**
     * Reglas por fila: artículo existente y no eliminado, no repetido en el archivo; precio mayor que 0 (hasta
     * 999.999.999.999); tarifa de IVA que exista entre las opciones vigentes de VatRates.
     */
    public function rules(): array
    {
        return [
            'article_code' => ['required', 'string', Rule::exists(Article::class, 'code')->whereNull('deleted_at'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (isset($this->seen[(string) $value])) {
                        $fail('El artículo está repetido en el archivo.');
                    }
                    $this->seen[(string) $value] = true;
                }],
            'unit_price' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'vat_rate' => ['required', 'numeric', function (string $attribute, mixed $value, Closure $fail): void {
                if (! VatRates::isValid($value)) {
                    $fail('La tarifa de IVA no es una de las vigentes: '.implode(', ', VatRates::options()).'.');
                }
            }],
        ];
    }

    /**
     * Código en mayúscula; IVA "19%" o "0,19" → 19; precio con "$" o separadores de miles → número.
     *
     * Solo convierte valores de TEXTO: una tarifa escrita como fracción (mayor que 0 y menor que 1) se multiplica por
     * 100. Una celda numérica de Excel (ej. 0.19 con formato de porcentaje) llega como número y no se convierte.
     */
    public function prepare(array $row): array
    {
        if (is_string($row['article_code'] ?? null)) {
            $row['article_code'] = mb_strtoupper($row['article_code']);
        }

        // IVA: acepta "19", "19 %", "19,5" y la fracción de una celda con formato de porcentaje (0,19 llega como el
        // número 0.19, o como texto "0.19"): un valor entre 0 y 1 se multiplica por 100 (0.19 → 19).
        if (is_string($row['vat_rate'] ?? null) || is_float($row['vat_rate'] ?? null) || is_int($row['vat_rate'] ?? null)) {
            $rate = str_replace(['%', ' ', ','], ['', '', '.'], (string) $row['vat_rate']);
            $row['vat_rate'] = is_numeric($rate) && (float) $rate > 0 && (float) $rate < 1 ? (string) round((float) $rate * 100, 2) : $rate;
        }

        // Precio en texto con formato colombiano: "$ 1.234,56" → 1234.56 y "1.234" (punto de miles) → 1234. Un texto
        // como "1234.5" (un solo punto sin tres cifras después) se deja como decimal.
        if (is_string($row['unit_price'] ?? null)) {
            $price = str_replace(['$', ' '], '', $row['unit_price']);

            if (! is_numeric($price) || preg_match('/^\d{1,3}(\.\d{3})+$/', $price) === 1) {
                $price = str_replace(['.', ','], ['', '.'], $price);
            }

            $row['unit_price'] = $price;
        }

        return $row;
    }

    /** Agrega el artículo a la lista o, si ya está (no eliminado), actualiza su precio e IVA con SavePriceListItem. */
    public function save(array $data, ?Model $existing): void
    {
        $articleId = (int) Article::query()->where('code', $data['article_code'])->value('id');
        $item = PriceListItem::query()->where('price_list_id', $this->list->id)->where('article_id', $articleId)->first();

        $this->saveItem->execute($this->list, [
            'article_id' => $articleId,
            'unit_price' => $data['unit_price'],
            'vat_rate' => (float) $data['vat_rate'],
        ], $item);
    }
}
