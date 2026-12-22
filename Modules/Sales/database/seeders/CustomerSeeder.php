<?php

declare(strict_types=1);

namespace Modules\Sales\Database\Seeders;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Models\GeographicLocation;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerLegacyUpdate;
use Modules\Sales\App\Models\CustomerVersion;
use RuntimeException;

/**
 * Carga inicial de clientes desde las hojas sales_customers y sales_customer_shareholders de database/DB.xlsx
 * (2026-12-22). Las filas salen de doc/clientes/Base de datos cliente V2.xlsx (hojas ACTIVO e INACTIVOS),
 * depuradas en doc/clientes/carga-clientes.xlsx (mismas hojas + REVISION con lo que se corrigió u omitió).
 *
 * Reglas (decisiones del usuario):
 * - Estado Activo/Inactivo según la hoja de origen. La hoja manda en los datos básicos y en el espacio reservado;
 *   una celda vacía no borra lo ya guardado (listado de precio y canal se diligencian después en la aplicación).
 * - Con fecha de actualización 2026: formato aprobado de ese año (vinculación si el cliente se vinculó en 2026,
 *   si no actualización) y vigente por 12 meses, con representante legal, contactos de pedidos y facturación y
 *   socios (porcentaje vacío = no informado). Sin información financiera ni declaraciones: no vienen en el archivo.
 * - Sin fecha 2026: cliente con sus datos básicos y sin formato digital; los años 2021-2025 quedan en
 *   sales_customer_legacy_updates. Se actualizará por el enlace del cliente.
 * - Vendedor: el nombre del archivo se guarda en linker_name y se asocia al usuario cuyo nombre completo contiene
 *   todas sus palabras (sin tildes ni mayúsculas) si hay uno solo entre los vendedores (Customer::sellerOptions: usuarios
 *   activos con cargo de vendedor); si no, queda sin vendedor (el aviso del enlace va
 *   a los administradores) y se informa. Un vendedor ya asignado en la aplicación no se cambia.
 * - PEP: todo asociado lo es, más los marcados PEP en el archivo; riesgo con PersonType::riskLevel().
 * - Idempotente por identificación: el formato 2026 se crea una vez y en cada ejecución se reemplazan sus
 *   contactos y socios por los del archivo. Las filas con problemas se informan por consola con su número.
 */
final class CustomerSeeder extends Seeder
{
    /** Hojas de DB.xlsx que alimenta. */
    public const SHEETS = ['customers' => 'sales_customers', 'shareholders' => 'sales_customer_shareholders'];

    /** Años del sistema anterior que se guardan como historial. */
    private const LEGACY_YEARS = [2025, 2024, 2023, 2022, 2021];

    /** Año del formato digital que se carga como vigente. */
    private const CURRENT_YEAR = 2026;

    /** @var array<string, int> Código DANE → id del municipio. */
    private array $cities = [];

    /** @var array<int, string> id de usuario → nombre completo normalizado (sin tildes, en minúscula). */
    private array $users = [];

    /** @var array<string, int|null> Nombre del vendedor normalizado → usuario encontrado (null = ninguno o varios). */
    private array $sellers = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array{created: int, updated: int, forms: int, shareholders: int} */
    private array $stats = ['created' => 0, 'updated' => 0, 'forms' => 0, 'shareholders' => 0];

    public function run(): void
    {
        if (! DatabaseWorkbook::hasSheet(self::SHEETS['customers'])) {
            $this->command->warn('Clientes: DB.xlsx no tiene la hoja '.self::SHEETS['customers'].'; se omite la carga (pegue las hojas de doc/clientes/carga-clientes.xlsx).');

            return;
        }

        $shareholders = DatabaseWorkbook::hasSheet(self::SHEETS['shareholders']) ? DatabaseWorkbook::rows(self::SHEETS['shareholders']) : [];
        $this->load(DatabaseWorkbook::rows(self::SHEETS['customers']), $shareholders);

        $this->command->info("Clientes desde DB.xlsx: {$this->stats['created']} creados, {$this->stats['updated']} actualizados, "
            ."{$this->stats['forms']} formatos 2026 y {$this->stats['shareholders']} socios.");
        foreach ($this->warnings as $warning) {
            $this->command->warn($warning);
        }
    }

    /**
     * Carga las filas ya leídas (clave = número de fila de Excel). Pública para las pruebas con datos ficticios.
     *
     * @param  array<int, array<string, mixed>>  $customers
     * @param  array<int, array<string, mixed>>  $shareholders
     * @return list<string> Avisos de filas omitidas o corregidas.
     */
    public function load(array $customers, array $shareholders = []): array
    {
        $this->cities = GeographicLocation::query()->where('level', GeographicLevel::City)->pluck('id', 'code')->map(fn ($id) => (int) $id)->all();
        $this->users = array_map(fn (string $name) => $this->normalizeName($name), Customer::sellerOptions());
        $partners = [];
        foreach ($shareholders as $line => $row) {
            $partners[(string) $this->digits($row['identificacion_cliente'] ?? null)][$line] = $row;
        }

        DB::transaction(function () use ($customers, $partners): void {
            foreach ($customers as $line => $row) {
                $identification = $this->digits($row['identificacion'] ?? null);
                $name = $this->clean($row['nombre_razon_social'] ?? null);

                if ($identification === null || $name === null) {
                    $this->warnings[] = "Hoja sales_customers, fila {$line}: falta la identificación o el nombre; no se cargó.";

                    continue;
                }

                try {
                    $customer = $this->saveCustomer($identification, $name, $row, $line);
                    $this->saveLegacyYears($customer, $row, $line);
                    $date = $this->date($row['actualizacion_'.self::CURRENT_YEAR] ?? null, $line, 'actualizacion_'.self::CURRENT_YEAR);

                    if ($date !== null) {
                        $this->saveCurrentForm($customer, $row, $date, $partners[$identification] ?? []);
                    } elseif (isset($partners[$identification])) {
                        $this->warnings[] = "Socios de {$identification} no cargados: el cliente no tiene formato ".self::CURRENT_YEAR.'.';
                    }
                } catch (RuntimeException $exception) {
                    $this->warnings[] = "Hoja sales_customers, fila {$line}: {$exception->getMessage()}";
                }
            }
        });

        return $this->warnings;
    }

    /**
     * Crea o actualiza el cliente: datos básicos, espacio reservado, estado, PEP y riesgo.
     *
     * @param  array<string, mixed>  $row
     */
    private function saveCustomer(string $identification, string $name, array $row, int $line): Customer
    {
        $personType = mb_strtolower((string) ($row['tipo_persona'] ?? '')) === 'natural' ? PersonType::Natural : PersonType::Legal;
        $customer = Customer::withTrashed()->firstOrNew(['identification' => $identification]);
        $created = ! $customer->exists;
        $isAssociate = $this->yes($row['asociado'] ?? null);
        $isPep = $isAssociate || $this->yes($row['pep'] ?? null);
        $linkedBy = mb_strtolower((string) ($row['vinculado_por'] ?? '')) === 'vendedor' ? CustomerLinkedBy::Seller : CustomerLinkedBy::Company;

        $customer->fill(array_filter([
            'person_type' => $personType,
            'document_type' => IdentityDocumentType::tryFrom((string) ($row['tipo_documento'] ?? '')) ?? ($personType === PersonType::Legal ? IdentityDocumentType::Nit : IdentityDocumentType::CitizenshipCard),
            'name' => $this->limit($name, 255),
            'email' => $this->email($row['correo'] ?? null),
            'phone' => $this->limit($this->clean($row['telefono'] ?? null), 50),
            'address' => $this->limit($this->clean($row['direccion'] ?? null), 255),
            'municipality_id' => $this->city($row['municipio'] ?? null, $line),
            'price_list' => $this->clean($row['listado_precio'] ?? null),
            'channel' => $this->channel($row['canal'] ?? null),
            'commercial_segment' => $this->clean($row['segmento_comercial'] ?? null),
            'linked_on' => $this->date($row['fecha_vinculacion'] ?? null, $line, 'fecha_vinculacion')?->toDateString(),
        ], fn ($value) => $value !== null));

        $customer->is_associate = $isAssociate;
        $customer->linked_by = $linkedBy;
        $customer->linker_name = $linkedBy === CustomerLinkedBy::Seller ? $this->limit($this->clean($row['nombre_vinculador'] ?? null), 150) : null;
        $customer->seller_id = $linkedBy === CustomerLinkedBy::Seller ? ($customer->seller_id ?? $this->sellerFor($customer->linker_name, $line)) : null;
        $customer->is_pep = $isPep;
        $customer->risk_level = $customer->person_type->riskLevel($isPep);
        $customer->status = mb_strtolower((string) ($row['estado'] ?? '')) === 'inactivo' ? CustomerStatus::Inactive : CustomerStatus::Active;
        $customer->save();

        $this->stats[$created ? 'created' : 'updated']++;

        return $customer;
    }

    /**
     * Años 2021-2025 del sistema anterior (uno por año; el año lo da la columna).
     *
     * @param  array<string, mixed>  $row
     */
    private function saveLegacyYears(Customer $customer, array $row, int $line): void
    {
        foreach (self::LEGACY_YEARS as $year) {
            $date = $this->date($row["actualizacion_{$year}"] ?? null, $line, "actualizacion_{$year}");

            if ($date !== null) {
                CustomerLegacyUpdate::withTrashed()->updateOrCreate(
                    ['customer_id' => $customer->id, 'year' => $year],
                    ['updated_on' => $date->toDateString(), 'deleted_at' => null],
                );
            }
        }
    }

    /**
     * Formato 2026 aprobado y vigente: se crea una sola vez (una versión por año) y en cada ejecución se
     * reemplazan sus contactos y socios por los del archivo.
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, array<string, mixed>>  $partners
     */
    private function saveCurrentForm(Customer $customer, array $row, CarbonImmutable $date, array $partners): void
    {
        $version = $customer->versions()->whereYear('created_at', self::CURRENT_YEAR)->where('status', CustomerVersionStatus::Approved)->first();

        if ($version === null) {
            $legal = $customer->person_type === PersonType::Legal;
            $version = $customer->versions()->make([
                'number' => (int) $customer->versions()->max('number') + 1,
                'request_type' => $customer->linked_on?->year === self::CURRENT_YEAR ? CustomerRequestType::Linkage : CustomerRequestType::Update,
                'status' => CustomerVersionStatus::Approved,
                'person_type' => $customer->person_type,
                'document_type' => $customer->document_type,
                'identification' => $customer->identification,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'municipality_id' => $customer->municipality_id,
                'department_id' => $customer->municipality_id === null ? null : GeographicLocation::query()->whereKey($customer->municipality_id)->value('parent_id'),
                'country_id' => GeographicLocation::colombiaId(),
                'legal_representative_name' => $legal ? $this->limit($this->clean($row['representante_legal'] ?? null), 255) : null,
                'legal_representative_document_type' => $legal && $this->digits($row['identificacion_rl'] ?? null) !== null ? IdentityDocumentType::CitizenshipCard : null,
                'legal_representative_identification' => $legal ? $this->limit($this->digits($row['identificacion_rl'] ?? null), 20) : null,
                'declares_pep' => ! $customer->is_associate && $customer->is_pep,
                'is_pep' => $customer->is_pep,
                'risk_level' => $customer->risk_level,
                'orders_reception_schedule' => $this->limit($this->clean($row['recepcion_pedidos'] ?? null), 255),
            ]);
            // Fecha del formato = la de la actualización 2026 (created_at no es asignable en masa).
            $version->created_at = $date->setTime(12, 0);
            $version->save();
            $this->stats['forms']++;
        }

        $customer->update(['current_version_id' => $version->id, 'next_update_on' => $version->created_at->addMonths(12)->toDateString()]);
        $this->syncContacts($version, $row);
        $this->syncShareholders($version, $customer, $partners);
    }

    /**
     * Pedidos = encargado de compras; segundo de pedidos = gerente; facturación electrónica = su correo.
     *
     * @param  array<string, mixed>  $row
     */
    private function syncContacts(CustomerVersion $version, array $row): void
    {
        $version->contacts()->delete();
        $contacts = [
            CustomerContactRole::OrdersPrimary->value => ['contacto_pedidos', 'telefono_pedidos', 'correo_pedidos', 'Encargado de compras'],
            CustomerContactRole::OrdersSecondary->value => ['contacto_pedidos_2', 'telefono_pedidos_2', 'correo_pedidos_2', 'Gerente'],
            CustomerContactRole::Billing->value => [null, null, 'correo_facturacion', null],
        ];

        foreach ($contacts as $role => [$name, $phone, $email, $jobTitle]) {
            $data = [
                'name' => $name === null ? null : $this->limit($this->clean($row[$name] ?? null), 150),
                'phone' => $phone === null ? null : $this->limit($this->clean($row[$phone] ?? null), 50),
                'email' => $this->email($row[$email] ?? null),
            ];

            if (array_filter($data) !== []) {
                $version->contacts()->create(['role' => $role, ...$data, 'job_title' => $data['name'] === null ? null : $jobTitle]);
            }
        }
    }

    /**
     * Socios del archivo (solo jurídica), sin repetir identificación; el porcentaje es opcional.
     *
     * @param  array<int, array<string, mixed>>  $partners
     */
    private function syncShareholders(CustomerVersion $version, Customer $customer, array $partners): void
    {
        $version->shareholders()->delete();

        if ($partners !== [] && $customer->person_type === PersonType::Natural) {
            $this->warnings[] = "Socios de {$customer->identification} omitidos: es persona natural.";

            return;
        }

        $seen = [];
        foreach ($partners as $line => $partner) {
            $identification = $this->digits($partner['identificacion'] ?? null);
            $name = $this->clean($partner['nombre'] ?? null);
            $percentage = is_numeric($partner['porcentaje'] ?? null) ? (float) $partner['porcentaje'] : null;

            if ($identification === null || $name === null || isset($seen[$identification])) {
                $this->warnings[] = "Hoja sales_customer_shareholders, fila {$line}: socio sin identificación o nombre, o repetido; no se cargó.";

                continue;
            }

            $seen[$identification] = true;
            $version->shareholders()->create([
                'document_type' => IdentityDocumentType::tryFrom((string) ($partner['tipo_documento'] ?? '')) ?? IdentityDocumentType::CitizenshipCard,
                'identification' => $this->limit($identification, 20),
                'name' => $this->limit(mb_strtoupper($name), 255),
                'ownership_percentage' => $percentage,
            ]);
            $this->stats['shareholders']++;
        }
    }

    /** "23001 - Montería" → id del municipio; código inexistente → aviso y null. */
    private function city(mixed $value, int $line): ?int
    {
        $code = $this->clean(explode('-', (string) $value)[0]);

        if ($code === null) {
            return null;
        }

        if (! isset($this->cities[$code])) {
            $this->warnings[] = "Hoja sales_customers, fila {$line}: el municipio \"{$value}\" no existe; queda vacío.";

            return null;
        }

        return $this->cities[$code];
    }

    /** "Institucional" / "Comercial" → valor del canal; otro texto → null (se diligencia en la aplicación). */
    /** Usuario vendedor cuyo nombre completo contiene todas las palabras del nombre del archivo (uno solo). */
    private function sellerFor(?string $name, int $line): ?int
    {
        if ($name === null) {
            return null;
        }

        $key = $this->normalizeName($name);

        if (! array_key_exists($key, $this->sellers)) {
            $words = array_filter(explode(' ', $key), fn (string $word) => mb_strlen($word) > 2);
            $matches = array_keys(array_filter($this->users, fn (string $full) => $words !== []
                && array_filter($words, fn (string $word) => ! str_contains(" {$full} ", " {$word} ")) === []));
            $this->sellers[$key] = count($matches) === 1 ? (int) $matches[0] : null;

            if ($this->sellers[$key] === null) {
                $this->warnings[] = "Hoja sales_customers, fila {$line}: el vendedor \"{$name}\" no coincide con un solo vendedor (usuario activo con cargo de vendedor); asígnalo en el cliente (sus clientes quedan sin vendedor).";
            }
        }

        return $this->sellers[$key];
    }

    private function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($name))));
    }

    private function channel(mixed $value): ?string
    {
        return match (mb_strtolower((string) $this->clean($value))) {
            'institucional', 'institutional' => 'institutional',
            'comercial', 'commercial' => 'commercial',
            default => null,
        };
    }

    /** Fecha de la celda (serie de Excel, AAAA-MM-DD o DD/MM/AAAA) o null; una fecha inválida se informa. */
    private function date(mixed $value, int $line, string $column): ?CarbonImmutable
    {
        try {
            $date = DatabaseWorkbook::date($value);
        } catch (RuntimeException $exception) {
            $this->warnings[] = "Hoja sales_customers, fila {$line}, {$column}: {$exception->getMessage()} Se omite.";

            return null;
        }

        return $date === null ? null : CarbonImmutable::parse($date);
    }

    private function yes(mixed $value): bool
    {
        return in_array(mb_strtoupper((string) $this->clean($value)), ['SI', 'SÍ', 'X', '1'], true);
    }

    /** Texto con espacios reducidos a uno; null si queda vacío. */
    private function clean(mixed $value): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $text === '' ? null : $text;
    }

    /** Solo los dígitos; null si no hay ninguno. */
    private function digits(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /** Primer correo válido de la celda, en minúscula y máximo 150. */
    private function email(mixed $value): ?string
    {
        foreach (preg_split('/[\s\/;,]+/', (string) $this->clean($value)) ?: [] as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                return mb_strtolower(mb_substr($candidate, 0, 150));
            }
        }

        return null;
    }

    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
