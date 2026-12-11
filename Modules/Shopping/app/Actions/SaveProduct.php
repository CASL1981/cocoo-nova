<?php

namespace Modules\Shopping\App\Actions;

use Modules\Shopping\App\Models\Product;

/**
 * Punto único de escritura de los productos del catálogo de Compras (pantalla e importación).
 */
final class SaveProduct
{
    /**
     * Crea el producto o actualiza el recibido.
     *
     * @param  array<string, mixed>  $data  datos validados de ProductForm::payload() o de la importación
     */
    public function execute(array $data, ?Product $product = null): Product
    {
        $product ??= new Product;
        $product->fill($data)->save();

        return $product;
    }
}
