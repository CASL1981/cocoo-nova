<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Administrative\App\Models\Article;

/**
 * Formulario de creación y edición de un artículo. El código lo asigna SaveArticle y el estado se
 * gestiona con la acción de activar/inactivar; la foto se valida y guarda en el componente.
 */
final class ArticleForm extends Form
{
    use SanitizesPayload;

    // Artículo en edición; null cuando se crea uno nuevo.
    public ?Article $article = null;

    public string $name = '';

    public ?string $brand = null;

    public ?string $description = null;

    public string $category = '';

    public string $unit = '';

    public int|string|null $preferred_provider_id = null;

    public bool $is_stocked = false;

    // Stock mínimo del kardex (solo inventario propio); vacío = sin alerta.
    public int|string|null $min_stock = null;

    public int|string|null $max_request_quantity = null;

    public function setArticle(Article $article): void
    {
        $this->article = $article;
        $this->fill([
            'name' => $article->name,
            'brand' => $article->brand,
            'description' => $article->description,
            'category' => $article->category,
            'unit' => $article->unit,
            'preferred_provider_id' => $article->preferred_provider_id,
            'is_stocked' => $article->is_stocked,
            'min_stock' => $article->min_stock,
            'max_request_quantity' => $article->max_request_quantity,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150', Rule::unique(Article::class, 'name')->ignore($this->article)],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['required', 'string', Rule::in(array_keys(Article::categoryOptions($this->article?->category)))],
            'unit' => ['required', 'string', Rule::in(array_keys(Article::unitOptions($this->article?->unit)))],
            'preferred_provider_id' => ['required', 'integer', Rule::in(array_keys(Article::providerOptions($this->article?->preferred_provider_id)))],
            'is_stocked' => ['boolean'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'max_request_quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'name.unique' => 'Ya existe un artículo con este nombre (puede estar eliminado).',
            'unit.in' => 'Elige una unidad de la lista (se administran en Características).',
            'category.in' => 'Elige una categoría de la lista (se administran en Características).',
            'preferred_provider_id.in' => 'Elige un proveedor con vinculación administrativa activa.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre', 'brand' => 'marca', 'description' => 'descripción', 'category' => 'categoría',
            'unit' => 'unidad', 'preferred_provider_id' => 'proveedor', 'max_request_quantity' => 'cantidad máxima por mes', 'min_stock' => 'stock mínimo',
        ];
    }

    /**
     * Datos validados y limpios listos para persistir; el nombre se valida ya en mayúscula.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $this->name = Article::normalizeName($this->name);

        $data = $this->sanitize($this->validate());
        $data['preferred_provider_id'] = (int) $data['preferred_provider_id'];
        $data['max_request_quantity'] = $data['max_request_quantity'] === null ? null : (int) $data['max_request_quantity'];
        // El mínimo solo aplica al inventario propio.
        $data['min_stock'] = $data['is_stocked'] && $data['min_stock'] !== null ? (int) $data['min_stock'] : null;

        return $data;
    }
}
