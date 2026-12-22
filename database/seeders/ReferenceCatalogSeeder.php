<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\GeographicLevel;
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga los catálogos de referencia desde database/data/*.csv (UTF-8, coma):
 * - countries.csv: países ISO 3166-1 alfa-2 con nombres en español (ICU).
 * - divipola.csv: departamentos y municipios del DANE (datos.gov.co, conjunto gdxc-w37w),
 *   cargados como departamentos de Colombia y sus ciudades.
 * - ciiu.csv: CIIU Rev. 4 A.C. de la DIAN (datos.gov.co, conjunto nuke-fusu).
 *
 * Ubicación geográfica: solo agrega los códigos que faltan; nunca sobrescribe lo que los
 * usuarios corrigieron en Configuración → Ubicación geográfica.
 *
 * CIIU: el archivo de la DIAN manda. Crea los códigos que faltan y sobrescribe la descripción de
 * los existentes en cada ejecución; no toca el estado ni restaura las eliminadas (eso se decide en
 * Configuración → Actividades económicas).
 *
 * No usa DB.xlsx: los CSV son datos públicos versionados en git. Todo corre en una transacción
 * (si falla un archivo no queda la carga a medias).
 */
final class ReferenceCatalogSeeder extends Seeder
{
    /** Carga ubicación geográfica y CIIU en una sola transacción. */
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->seedGeographicLocations();
            $this->seedEconomicActivities();
        });
    }

    /**
     * Inserta la jerarquía país → departamento → ciudad con insertOrIgnore: la llave única del código
     * descarta en silencio los que ya existen (incluidos los editados o eliminados en pantalla).
     *
     * Columnas esperadas: countries.csv (code, name); divipola.csv (department_code, department_name,
     * municipality_code, municipality_name), una fila por municipio. Todos nacen Activos y sin población.
     * Ejemplo: la fila "05,Antioquia,05001,Medellín" crea el departamento 05 (padre CO) y la ciudad
     * 05001 (padre el departamento 05).
     */
    private function seedGeographicLocations(): void
    {
        // insertOrIgnore no pasa por Eloquent: las fechas y el estado se llenan a mano.
        $now = now();
        $base = ['population' => null, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];

        $countries = array_map(fn (array $row) => [...$base, 'level' => GeographicLevel::Country->value, 'parent_id' => null,
            'code' => $row['code'], 'name' => $row['name']], $this->read('countries.csv'));
        GeographicLocation::insertOrIgnore($countries);

        $colombiaId = GeographicLocation::colombiaId() ?? throw new RuntimeException('Falta el país CO en countries.csv');
        $rows = $this->read('divipola.csv');

        // El DANE repite el departamento en cada municipio: se toma una vez por código.
        $departments = collect($rows)->unique('department_code')
            ->map(fn (array $row) => [...$base, 'level' => GeographicLevel::Department->value, 'parent_id' => $colombiaId,
                'code' => $row['department_code'], 'name' => $row['department_name']])
            ->values()->all();
        GeographicLocation::insertOrIgnore($departments);

        // Id real de cada departamento (incluidos los eliminados, que siguen ocupando su código) para enlazar las ciudades.
        $departmentIds = GeographicLocation::withTrashed()->where('level', GeographicLevel::Department)->pluck('id', 'code');

        $cities = array_map(fn (array $row) => [...$base, 'level' => GeographicLevel::City->value,
            'parent_id' => $departmentIds[$row['department_code']], 'code' => $row['municipality_code'], 'name' => $row['municipality_name']], $rows);

        // Lotes de 500 (~1.100 municipios) para no superar el límite de parámetros por consulta.
        foreach (array_chunk($cities, 500) as $chunk) {
            GeographicLocation::insertOrIgnore($chunk);
        }
    }

    /**
     * Upsert por código: sobrescribe la descripción; las nuevas nacen activas (valor por defecto de la columna).
     * ciiu.csv trae las columnas code (con ceros a la izquierda, ej. "0010") y description.
     */
    private function seedEconomicActivities(): void
    {
        $rows = array_map(fn (array $row) => ['code' => $row['code'], 'description' => $row['description']], $this->read('ciiu.csv'));

        foreach (array_chunk($rows, 500) as $chunk) {
            EconomicActivity::upsert($chunk, ['code'], ['description']);
        }
    }

    /**
     * Filas del CSV como arreglos asociativos por encabezado (primera línea). Omite líneas en blanco
     * (fgetcsv devuelve [null]); el escape vacío ('') evita que "\" se trate como carácter especial.
     * Rechaza con RuntimeException si el archivo no se puede abrir.
     *
     * @return list<array<string, string>>
     */
    private function read(string $file): array
    {
        $path = database_path("data/{$file}");
        $handle = fopen($path, 'r') ?: throw new RuntimeException("No se pudo abrir {$path}");

        $headers = fgetcsv($handle, null, ',', '"', '') ?: [];
        $rows = [];

        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($line === [null]) {
                continue;
            }

            $rows[] = array_combine($headers, $line);
        }

        fclose($handle);

        return $rows;
    }
}
