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
 * 2026-11-17). La hoja ya trae los 203 artículos depurados del sistema anterior: nombres en mayúscula,
 * repetidos unificados, categorías y unidades normalizadas, sin "BOLSAS(NO UTILIZAR)".
 *
 * Columnas: name, brand, description, category (opción de supply_article_category; la crea si falta), unit (texto completo, crea la
 * opción de la característica supply_article_unit si falta), provider_nit, is_stocked (Sí/No),
 * min_stock, max_request_quantity, status (Activo/Inactivo), image (archivo en doc/articles/articles,
 * se copia si la carpeta existe) y legacy_ids (ids del sistema anterior separados por coma).
 *
 * El código ART-0001… se asigna en el orden de la hoja. Es idempotente: un artículo que ya existe
 * por nombre no se modifica.
 */
class AdministrativeArticleSeeder extends Seeder
{
    public const SHEET = 'administrative_articles';

    private const SOURCE_IMAGES = 'doc/articles/articles';

    public function run(SaveArticle $saveArticle): void
    {
        $providers = Provider::query()->pluck('id', 'identification');
        $categoryCharacteristic = Characteristic::query()->where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail();
        $unitCharacteristic = Characteristic::query()->where('code', Article::UNIT_CHARACTERISTIC_CODE)->firstOrFail();
        $created = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $index => $row) {
            $line = $index + 2;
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

    /** Copia la foto al disco public si el archivo está en la carpeta local de imágenes. */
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
