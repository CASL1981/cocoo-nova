<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Article;

/**
 * Fábrica de artículos administrativos (tabla `administrative_articles`) para las pruebas.
 *
 * En la app el código lo asigna SaveArticle (ART-0001, ART-0002...); aquí se fija directamente.
 *
 * @extends Factory<Article>
 */
final class ArticleFactory extends Factory
{
    protected $model = Article::class;

    /**
     * Estado por defecto: artículo Activo de Papelería, unidad "UNIDAD", sin kardex
     * (`is_stocked` = false), sin tope mensual de pedido y con un proveedor preferido nuevo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // "ART-" + 5 dígitos que empiezan por 9 (ART-90000 a ART-99999, 10.000 valores): no choca
            // con los códigos reales de 4 dígitos. Ojo: Article::nextCode() toma el mayor número existente,
            // así que tras un artículo de fábrica el siguiente código asignado será ART-9xxxx + 1.
            'code' => Article::CODE_PREFIX.fake()->unique()->numerify('9####'),
            // Nombre en MAYÚSCULA y único, como lo normaliza Article::normalizeName().
            'name' => 'ARTÍCULO DE PRUEBA '.fake()->unique()->numerify('#####'),
            'brand' => null,
            'description' => null,
            // Texto de una opción de la característica `supply_article_category` (sembrada en la app).
            'category' => 'Papelería',
            'unit' => 'UNIDAD',
            // Proveedor nuevo SIN vinculación administrativa: basta para precios y órdenes en pruebas,
            // aunque Article::providerOptions() solo ofrece proveedores con vinculación activa.
            'preferred_provider_id' => Provider::factory(),
            'is_stocked' => false,
            'max_request_quantity' => null,
            'status' => 'active',
        ];
    }
}
