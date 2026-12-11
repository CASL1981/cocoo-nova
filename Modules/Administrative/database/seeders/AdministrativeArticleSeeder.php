<?php

namespace Modules\Administrative\Database\Seeders;

use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Provider;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Modules\Administrative\App\Actions\SaveArticle;
use Modules\Administrative\App\Models\Article;
use RuntimeException;

/**
 * Artículos desde la hoja "administrative_articles" de database/DB.xlsx (decisión del usuario del
 * 2026-11-17). La hoja ya trae los artículos depurados del sistema anterior: nombres en mayúscula,
 * repetidos unificados (los ids anteriores del repetido quedan en legacy_ids del que se conservó),
 * categorías y unidades normalizadas, sin "BOLSAS(NO UTILIZAR)".
 *
 * Columnas: name, brand, description, category (opción de supply_article_category; la crea si falta), unit (texto completo, crea la
 * opción de la característica supply_article_unit si falta), provider_nit, is_stocked (Sí/No),
 * min_stock, max_request_quantity, status (Activo/Inactivo), image (archivo en doc/articles/articles,
 * se copia si la carpeta existe) y legacy_ids (ids del sistema anterior separados por coma).
 *
 * Orden: lo llama AdministrativeDatabaseSeeder, después de ProviderSeeder (el proveedor preferido se busca por NIT),
 * CharacteristicOptionSeeder (deben existir las características de categoría y unidad) y antes de PriceListSeeder
 * (las listas buscan el artículo por nombre).
 *
 * El código ART-0001… lo asigna SaveArticle en el orden de la hoja (fila 2 = ART-0001 si la tabla estaba vacía).
 * Es idempotente: un artículo que ya existe por nombre (incluidos los eliminados) no se modifica.
 * Una fila con NIT inexistente, sin categoría o sin unidad detiene toda la carga con RuntimeException
 * (los artículos de filas anteriores ya quedaron creados: no hay transacción global).
 */
class AdministrativeArticleSeeder extends Seeder
{
    /** Nombre de la hoja de DB.xlsx (máximo 31 caracteres por límite de Excel). */
    public const SHEET = 'administrative_articles';

    /** Carpeta local (relativa a la raíz del proyecto, fuera de git) con las fotos del sistema anterior. */
    private const SOURCE_IMAGES = 'doc/articles/articles';

    /**
     * Recorre la hoja y crea cada artículo que falte con SaveArticle (punto único de reglas del artículo).
     *
     * Conversión de cada columna: brand en MAYÚSCULA; is_stocked = true solo con "sí", "si" o "1" (cualquier otro
     * valor, incluido vacío, es No); min_stock y max_request_quantity vacíos o no numéricos = null (sin mínimo / sin
     * tope); status = Inactivo solo si dice "inactivo", lo demás Activo; legacy_ids "12, 45" → [12, 45]
     * (vacío → null).
     */
    public function run(SaveArticle $saveArticle): void
    {
        // NIT (identification, sin DV) => id del proveedor, para resolver provider_nit sin una consulta por fila.
        $providers = Provider::query()->pluck('id', 'identification');
        $categoryCharacteristic = Characteristic::query()->where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail();
        $unitCharacteristic = Characteristic::query()->where('code', Article::UNIT_CHARACTERISTIC_CODE)->firstOrFail();
        $created = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $index => $row) {
            // Número real de la fila en Excel (clave que entrega DatabaseWorkbook::rows()).
            $line = $index;
            $name = Article::normalizeName((string) $row['name']);

            if (Article::withTrashed()->where('name', $name)->exists()) {
                continue;
            }

            $nit = (string) ($row['provider_nit'] ?? '');
            $category = filled($row['category'] ?? null) ? trim((string) $row['category']) : null;
            $unit = mb_strtoupper((string) ($row['unit'] ?? ''));

            match (true) {
                ! $providers->has($nit) => throw new RuntimeException(self::SHEET.", fila {$line}: no existe el proveedor con NIT \"{$nit}\"."),
                $category === null => throw new RuntimeException(self::SHEET.", fila {$line}: falta la categoría."),
                $unit === '' => throw new RuntimeException(self::SHEET.", fila {$line}: falta la unidad."),
                default => null,
            };

            // La unidad se guarda en MAYÚSCULA; si la opción no existe en supply_article_unit se crea Activa.
            CharacteristicOption::firstOrCreate(['characteristic_id' => $unitCharacteristic->id, 'name' => $unit], ['status' => Status::Active]);
            // La categoría usa el nombre de la opción existente sin distinguir mayúsculas; si no existe, la crea.
            $category = CharacteristicOption::query()->where('characteristic_id', $categoryCharacteristic->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($category)])->value('name')
                ?? CharacteristicOption::create(['characteristic_id' => $categoryCharacteristic->id, 'name' => $category, 'status' => Status::Active])->name;

            $article = $saveArticle->execute([
                'name' => $name,
                'brand' => filled($row['brand'] ?? null) ? mb_strtoupper((string) $row['brand']) : null,
                'description' => filled($row['description'] ?? null) ? (string) $row['description'] : null,
                'category' => $category,
                'unit' => $unit,
                'preferred_provider_id' => (int) $providers[$nit],
                'is_stocked' => in_array(mb_strtolower((string) ($row['is_stocked'] ?? '')), ['sí', 'si', '1'], true),
                'min_stock' => is_numeric($row['min_stock'] ?? null) ? (int) $row['min_stock'] : null,
                'max_request_quantity' => is_numeric($row['max_request_quantity'] ?? null) ? (int) $row['max_request_quantity'] : null,
                'legacy_ids' => array_values(array_map('intval', array_filter(explode(',', (string) ($row['legacy_ids'] ?? ''))))) ?: null,
                'status' => mb_strtolower((string) ($row['status'] ?? '')) === 'inactivo' ? Status::Inactive : Status::Active,
            ]);

            $this->copyImage($article, (string) ($row['image'] ?? ''));
            $created++;
        }

        $this->command->info("Artículos administrativos creados desde DB.xlsx: {$created}.");
    }

    /**
     * Copia la foto al disco public (Article::IMAGE_DIRECTORY/{archivo}) si el archivo está en la carpeta local de
     * imágenes. Sin columna image o sin el archivo en el equipo, el artículo queda sin foto (no es error).
     * basename() descarta rutas que vengan en la celda para no leer fuera de la carpeta.
     */
    private function copyImage(Article $article, string $file): void
    {
        $file = basename($file);
        $source = base_path(self::SOURCE_IMAGES.'/'.$file);

        if ($file === '' || ! is_file($source)) {
            return;
        }

        $path = Article::IMAGE_DIRECTORY.'/'.$file;
        Storage::disk('public')->put($path, (string) file_get_contents($source));
        $article->image_path = $path;
        $article->save();
    }
}
