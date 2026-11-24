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

    public function __construct(
        private readonly PriceList $list,
        private readonly SavePriceListItem $saveItem = new SavePriceListItem,
    ) {}

    public function modelClass(): string
    {
        return PriceListItem::class;
    }

    public function columns(): array
    {
        return [
            'article_code' => 'Código del artículo',
            'unit_price' => 'Valor unitario antes de IVA',
            'vat_rate' => 'IVA (%)',
        ];
    }

    public function key(): ?string
    {
        return null;
    }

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

    /** Código en mayúscula; IVA "19%" o 0.19 → 19; precio con "$" o separadores de miles → número. */
    public function prepare(array $row): array
    {
        if (is_string($row['article_code'] ?? null)) {
            $row['article_code'] = mb_strtoupper($row['article_code']);
        }

        if (is_string($row['vat_rate'] ?? null)) {
            $rate = str_replace(['%', ' ', ','], ['', '', '.'], $row['vat_rate']);
            $row['vat_rate'] = is_numeric($rate) && (float) $rate > 0 && (float) $rate < 1 ? (string) round((float) $rate * 100, 2) : $rate;
        }

        if (is_string($row['unit_price'] ?? null) && ! is_numeric($row['unit_price'])) {
            // Formato colombiano: $ 1.234,56 → 1234.56.
            $row['unit_price'] = str_replace(['$', ' ', '.', ','], ['', '', '', '.'], $row['unit_price']);
        }

        return $row;
    }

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
