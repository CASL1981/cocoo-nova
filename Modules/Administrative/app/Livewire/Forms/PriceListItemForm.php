<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Forms;

use App\Enums\Status;
use App\Livewire\Concerns\SanitizesPayload;
use App\Support\VatRates;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Formulario de un precio de la lista. Que el artículo no se repita en la lista lo valida
 * SavePriceListItem.
 */
final class PriceListItemForm extends Form
{
    use SanitizesPayload;

    // Ítem en edición; null cuando se agrega uno nuevo.
    public ?PriceListItem $item = null;

    public int|string|null $article_id = null;

    // Valor unitario ANTES de IVA, en pesos.
    public int|float|string|null $unit_price = null;

    // Tarifa de IVA (clave de VatRates::options(), ej. "19"). Las tarifas viven en la característica
    // `vat_rates`, nunca fijas en código.
    public string $vat_rate = '';

    /**
     * Carga el precio a editar; la tarifa guardada (decimal) se convierte a la clave del select.
     */
    public function setItem(PriceListItem $item): void
    {
        $this->item = $item;
        $this->article_id = $item->article_id;
        $this->unit_price = $item->unit_price;
        $this->vat_rate = VatRates::key($item->vat_rate);
    }

    /**
     * Artículos activos (más el ya guardado), como "ART-0001 · NOMBRE", ordenados por nombre.
     * El artículo ya guardado se incluye aunque esté inactivo para no perderlo al editar.
     *
     * @param  int|null  $keepId  Id del artículo del precio en edición (null al agregar).
     * @return array<int, string>
     */
    public static function articleOptions(?int $keepId = null): array
    {
        return Article::query()
            ->where(fn ($query) => $query->where('status', Status::Active)->when($keepId, fn ($inner) => $inner->orWhere('id', $keepId)))
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Article $article) => [$article->id => "{$article->code} · {$article->name}"])
            ->all();
    }

    /**
     * Reglas: artículo activo (o el ya guardado), precio mayor que cero y hasta 999.999.999.999,
     * y tarifa de IVA de la lista de Características (o la ya guardada).
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'article_id' => ['required', 'integer', Rule::in(array_keys(self::articleOptions($this->item?->article_id)))],
            'unit_price' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'vat_rate' => ['required', 'numeric', Rule::in(array_keys(VatRates::options($this->item?->vat_rate)))],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['article_id.in' => 'Elige un artículo activo.', 'vat_rate.in' => 'Elige una tarifa de IVA de la lista (se administran en Características).'];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['article_id' => 'artículo', 'unit_price' => 'valor unitario', 'vat_rate' => 'IVA'];
    }

    /**
     * Datos validados listos para SavePriceListItem (artículo entero y tarifa como número).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        $data['article_id'] = (int) $data['article_id'];
        $data['vat_rate'] = (float) $data['vat_rate'];

        return $data;
    }
}
