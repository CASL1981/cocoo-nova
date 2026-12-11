<?php

namespace Modules\Shopping\Database\Seeders;

use App\Actions\Imports\ImportRows;
use Illuminate\Database\Seeder;
use Modules\Shopping\App\Imports\ProductImporter;
use Modules\Shopping\App\Models\Product;
use RuntimeException;

/**
 * Siembra el catálogo con los productos reales de database/DB.xlsx (hoja
 * shopping_products), con las mismas columnas y reglas que la importación
 * de la pantalla. Sin el archivo, o en pruebas, usa la factory.
 *
 * Lo llama ShoppingDatabaseSeeder, que DatabaseSeeder invoca después de los usuarios y antes de los proveedores.
 */
class ProductSeeder extends Seeder
{
    /** Archivo de la carga inicial dentro de database/ (fuera de git). */
    private const SOURCE_FILE = 'DB.xlsx';

    /** Hoja con el catálogo de productos (columnas de ProductImporter). */
    private const SOURCE_SHEET = 'shopping_products';

    /**
     * En el ambiente testing o si falta DB.xlsx crea 50 productos ficticios con la factory. Si no, importa la hoja
     * con ImportRows + ProductImporter: todo o nada, upsert por la clave del importador (incluidos eliminados), así
     * que volver a correrlo actualiza en lugar de duplicar. Con cualquier error de validación no se guarda nada y
     * lanza RuntimeException con la lista de errores ("Fila N: …").
     */
    public function run(ImportRows $importRows): void
    {
        $path = database_path(self::SOURCE_FILE);

        if (app()->environment('testing') || ! is_file($path)) {
            Product::factory()->count(50)->create();

            return;
        }

        $result = $importRows->execute(new ProductImporter, $path, self::SOURCE_SHEET);

        if ($result->failed()) {
            throw new RuntimeException("No se sembraron productos, el archivo tiene errores:\n".implode("\n", $result->errors));
        }

        $this->command->info("Productos importados desde {$path}: {$result->created} creado(s), {$result->updated} actualizado(s).");
    }
}
