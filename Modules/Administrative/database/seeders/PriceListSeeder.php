<?php

namespace Modules\Administrative\Database\Seeders;

use App\Enums\Status;
use App\Models\Provider;
use App\Support\VatRates;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Actions\SavePriceList;
use Modules\Administrative\App\Actions\SavePriceListItem;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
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
 */
class PriceListSeeder extends Seeder
{
    public function run(SavePriceList $saveList, SavePriceListItem $saveItem): void
    {
        $providers = Provider::query()->pluck('id', 'identification');
        $articles = Article::query()->pluck('id', 'name');
        $lists = [];
        $created = 0;

        DB::transaction(function () use ($providers, $articles, $saveList, $saveItem, &$lists, &$created): void {
            foreach (DatabaseWorkbook::rows('administrative_price_lists') as $index => $row) {
                $nit = (string) $row['provider_nit'];
                $providerId = $providers[$nit] ?? throw new RuntimeException('administrative_price_lists, fila '.($index + 2).": no existe el proveedor {$nit}.");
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
                $line = 'administrative_price_list_items, fila '.($index + 2);
                $list = $lists[$row['provider_nit'].'|'.mb_strtoupper((string) $row['list_name'])]
                    ?? throw new RuntimeException("{$line}: la lista \"{$row['list_name']}\" no está en administrative_price_lists.");
                $articleId = $articles[Article::normalizeName((string) $row['article_name'])]
                    ?? throw new RuntimeException("{$line}: no existe el artículo \"{$row['article_name']}\".");

                if (! $list->pricesEditable()) {
                    throw new RuntimeException("{$line}: la lista \"{$list->name}\" está inactiva o eliminada; sus precios no se modifican.");
                }

                if (PriceListItem::query()->where('price_list_id', $list->id)->where('article_id', $articleId)->exists()) {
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

    /** Fecha Y-m-d en texto o número de serie de Excel. */
    private function date(mixed $value): string
    {
        return is_numeric($value)
            ? CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString()
            : CarbonImmutable::parse((string) $value)->toDateString();
    }
}
