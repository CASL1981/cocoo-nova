<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Administrative\App\Models\Article;

/**
 * Nombre de artículo único (en mayúscula, incluidos los eliminados) para la importación: ignora el
 * artículo de la misma fila, que se identifica por su código.
 *
 * Ej.: la fila con code ART-0005 y nombre "Resma carta" no choca con el propio ART-0005, pero sí con otro
 * artículo llamado "RESMA CARTA". Una fila sin código (artículo nuevo) se compara contra todos.
 */
final class UniqueArticleName implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> Datos completos de la fila que se valida (Laravel los entrega con setData). */
    private array $data = [];

    /**
     * Recibe la fila completa para conocer su código.
     *
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Falla si otro artículo (incluso eliminado) ya tiene el nombre normalizado (mayúscula, espacios simples).
     * Valores que no son texto se dejan a las demás reglas (required, string).
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $code = $this->data['code'] ?? null;

        $taken = Article::withTrashed()
            ->where('name', Article::normalizeName($value))
            ->when(is_string($code) && $code !== '', fn ($query) => $query->where('code', '!=', $code))
            ->exists();

        if ($taken) {
            $fail('Ya existe otro artículo con este nombre (puede estar eliminado).');
        }
    }
}
