<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Imports;

use App\Contracts\RowImporter;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Administrative\App\Actions\SaveArticle;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Rules\UniqueArticleName;

/**
 * Importación masiva de artículos (Administrativo → Artículos).
 *
 * Clave: código. Con código existente (aunque esté eliminado) se actualiza; con código vacío se crea
 * un artículo nuevo y recibe el siguiente consecutivo. El proveedor se indica por su NIT y debe tener
 * vinculación administrativa activa. La categoría debe ser una opción de Características; estado e
 * inventario propio aceptan la etiqueta (Activo, Sí) o el valor interno.
 */
final class ArticleImporter implements RowImporter
{
    public function __construct(private readonly SaveArticle $saveArticle = new SaveArticle) {}

    public function modelClass(): string
    {
        return Article::class;
    }

    public function columns(): array
    {
        return [
            'code' => 'Código (vacío = nuevo)',
            'name' => 'Nombre',
            'brand' => 'Marca',
            'description' => 'Descripción',
            'category' => 'Categoría',
            'unit' => 'Unidad',
            'provider_nit' => 'NIT del proveedor',
            'is_stocked' => 'Inventario propio (Sí/No)',
            'min_stock' => 'Stock mínimo',
            'max_request_quantity' => 'Cantidad máxima por mes',
            'status' => 'Estado',
        ];
    }

    public function key(): string
    {
        return 'code';
    }

    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', Rule::exists(Article::class, 'code')],
            'name' => ['required_without:code', 'nullable', 'string', 'max:150', new UniqueArticleName],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['required_without:code', 'nullable', 'string', Rule::in(array_keys(Article::categoryOptions()))],
            'unit' => ['required_without:code', 'nullable', 'string', Rule::in(array_keys(Article::unitOptions()))],
            'provider_nit' => ['required_without:code', 'nullable', 'string', Rule::in(
                Provider::query()->activeFor(ProviderScope::Administrative)->pluck('identification')->all()
            )],
            'is_stocked' => ['nullable', 'boolean'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'max_request_quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['nullable', Rule::enum(Status::class)],
        ];
    }

    public function prepare(array $row): array
    {
        if (is_string($row['name'] ?? null)) {
            $row['name'] = Article::normalizeName($row['name']);
        }

        if (is_string($row['unit'] ?? null)) {
            $row['unit'] = mb_strtoupper($row['unit']);
        }

        if (is_string($row['category'] ?? null)) {
            // Se acepta sin distinguir mayúsculas y se guarda con el nombre de la opción (ej. "aseo" → "Aseo").
            $row['category'] = $this->byLabel($row['category'], Article::categoryOptions());
        }

        if (is_string($row['status'] ?? null)) {
            $row['status'] = $this->byLabel($row['status'], Status::options());
        }

        if (is_string($row['is_stocked'] ?? null)) {
            $flag = mb_strtolower($row['is_stocked']);
            $row['is_stocked'] = match ($flag) {
                'sí', 'si', '1', 'true' => true,
                'no', '0', 'false' => false,
                default => $row['is_stocked'],
            };
        }

        return $row;
    }

    public function save(array $data, ?Model $existing): void
    {
        if (array_key_exists('provider_nit', $data)) {
            if ($data['provider_nit'] !== null) {
                $data['preferred_provider_id'] = Provider::query()->where('identification', $data['provider_nit'])->value('id');
            }
            unset($data['provider_nit']);
        }

        // Un vacío en una columna obligatoria o de estado conserva el valor actual.
        foreach (['name', 'category', 'unit', 'status', 'is_stocked'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                unset($data[$field]);
            }
        }

        $this->saveArticle->execute($data, $existing instanceof Article ? $existing : null);
    }

    /**
     * Valor interno a partir de la etiqueta (sin distinguir mayúsculas); si no coincide, el texto en
     * minúscula para que la validación lo rechace o lo acepte como valor.
     *
     * @param  array<string, string>  $options
     */
    private function byLabel(string $value, array $options): string
    {
        $byLabel = array_change_key_case(array_flip($options));

        return $byLabel[mb_strtolower($value)] ?? mb_strtolower($value);
    }
}
