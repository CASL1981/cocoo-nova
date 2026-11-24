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
 */
final class UniqueArticleName implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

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
