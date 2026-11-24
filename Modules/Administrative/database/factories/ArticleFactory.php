<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Article;

/**
 * @extends Factory<Article>
 */
final class ArticleFactory extends Factory
{
    protected $model = Article::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Article::CODE_PREFIX.fake()->unique()->numerify('9####'),
            'name' => 'ARTÍCULO DE PRUEBA '.fake()->unique()->numerify('#####'),
            'brand' => null,
            'description' => null,
            'category' => 'Papelería',
            'unit' => 'UNIDAD',
            'preferred_provider_id' => Provider::factory(),
            'is_stocked' => false,
            'max_request_quantity' => null,
            'status' => 'active',
        ];
    }
}
