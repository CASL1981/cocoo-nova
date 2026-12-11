<?php

namespace Modules\Administrative\Database\Seeders;

use App\Enums\Status;
use App\Models\Provider;
use App\Support\VatRates;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Actions\SavePriceList;
use Modules\Administrative\App\Actions\SavePriceListItem;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use RuntimeException;

/**
 * Listas de precios desde database/DB.xlsx (decisión del usuario del 2026-11-17):
 * - administrative_price_lists: provider_nit, name, valid_from, valid_to (vacío = sin fin), status.
 * - administrative_price_list_items: provider_nit, list_name, article_name, unit_price (antes de IVA) y
 *   vat_rate (debe ser una tarifa de la característica "Tarifas de IVA"). La marca es la del artículo.
 *
 * DATOS DE PRUEBA: la lista inicial ("LISTA 2026 (PRUEBAS)") toma el costo e IVA del sistema anterior
 * (doc/articulos.csv, última actualización feb. 2025) y queda vigente para probar; los precios reales
 * se cargan después con la importación de la pantalla. COODESCOR no lleva lista (inventario propio).
 * Es idempotente: no repite listas (proveedor + nombre) ni artículos dentro de una lista.
 *
 * Corre después de AdministrativeArticleSeeder (busca el artículo por nombre) y de ProviderSeeder (proveedor por NIT).
 * Todo va en una transacción: cualquier fila que no casa (proveedor, lista o artículo inexistente, tarifa de IVA
 * fuera del catálogo, lista inactiva) lanza una excepción y no queda ninguna lista ni precio a medias.
 */
class PriceListSeeder extends Seeder
{
    /**
     * Primero crea (o reutiliza, incluso si está eliminada) cada lista de la hoja de encabezados y la indexa por
     * "NIT|NOMBRE EN MAYÚSCULA"; luego agrega cada precio a su lista con SavePriceListItem (que valida que la lista
     * admita cambios, artículo único por lista y tarifa). Nombre de lista y list_name se comparan en MAYÚSCULA; status = Inactivo
     * solo si la celda dice "inactivo". unit_price es el valor unitario antes de IVA y vat_rate el porcentaje
     * (ej. 19 → precio con IVA = unit_price × 1,19).
     */
    public function run(SavePriceList $saveList, SavePriceListItem $saveItem): void
    {
        $providers = Provider::query()->pluck('id', 'identification');
        $articles = Article::query()->pluck('id', 'name');
        $lists = [];
        $created = 0;

        DB::transaction(function () use ($providers, $articles, $saveList, $saveItem, &$lists, &$created): void {
            foreach (DatabaseWorkbook::rows('administrative_price_lists') as $index => $row) {
                $nit = (string) $row['provider_nit'];
                $providerId = $providers[$nit] ?? throw new RuntimeException('administrative_price_lists, fila '.$index.": no existe el proveedor {$nit}.");
                $name = mb_strtoupper((string) $row['name']);

                $list = PriceList::withTrashed()->where('provider_id', $providerId)->where('name', $name)->first()
                    ?? $saveList->execute([
                        'provider_id' => $providerId,
                        'name' => $name,
                        'valid_from' => $this->date($row['valid_from']),
                        'valid_to' => filled($row['valid_to'] ?? null) ? $this->date($row['valid_to']) : null,
                        'status' => mb_strtolower((string) ($row['status'] ?? '')) === 'inactivo' ? Status::Inactive : Status::Active,
                    ]);

                $lists["{$nit}|{$name}"] = $list;
            }

            foreach (DatabaseWorkbook::rows('administrative_price_list_items') as $index => $row) {
                $line = 'administrative_price_list_items, fila '.$index;
                $list = $lists[$row['provider_nit'].'|'.mb_strtoupper((string) $row['list_name'])]
                    ?? throw new RuntimeException("{$line}: la lista \"{$row['list_name']}\" no está en administrative_price_lists.");
                $articleId = $articles[Article::normalizeName((string) $row['article_name'])]
                    ?? throw new RuntimeException("{$line}: no existe el artículo \"{$row['article_name']}\".");

                if (PriceListItem::query()->where('price_list_id', $list->id)->where('article_id', $articleId)->exists()) {
                    continue;
                }

                // Precio nuevo en una lista inactiva o eliminada (2026-12-10): se informa y se omite, sin detener la
                // carga (antes fallaba toda la siembra de listas aunque no hubiera nada nuevo).
                if (! $list->pricesEditable()) {
                    $this->command->warn("{$line}: la lista \"{$list->name}\" está inactiva o eliminada; el precio no se cargó.");

                    continue;
                }

                if (! VatRates::isValid($row['vat_rate'])) {
                    throw new RuntimeException("{$line}: la tarifa de IVA {$row['vat_rate']} no está en la característica Tarifas de IVA.");
                }

                $saveItem->execute($list, [
                    'article_id' => (int) $articleId,
                    'unit_price' => (float) $row['unit_price'],
                    'vat_rate' => (float) $row['vat_rate'],
                ]);
                $created++;
            }
        });

        $this->command->info('Listas de precios desde DB.xlsx: '.count($lists)." lista(s), {$created} precio(s) nuevos.");
    }

    /**
     * Fecha de la celda como Y-m-d con el lector común (serie de Excel, AAAA-MM-DD o DD/MM/AAAA; 2026-12-10).
     * Vacía o no válida detiene la carga con el mensaje de DatabaseWorkbook::date().
     */
    private function date(mixed $value): string
    {
        return DatabaseWorkbook::date($value) ?? throw new RuntimeException('Fecha vacía en administrative_price_lists.');
    }
}
