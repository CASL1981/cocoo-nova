<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Enums\PersonType;
use App\Enums\ProviderContactRole;
use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderRequestType;
use App\Enums\ProviderScope;
use App\Enums\ProviderVersionStatus;
use App\Models\GeographicLocation;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Carga única del histórico del FO-300-01 de los proveedores administrativos desde los archivos
 * del sistema anterior: doc/proveedores/Administrativos 2024.xlsx y Administrativos 2025.xlsx
 * (decisión del usuario, 2026-11-06). DatabaseSeeder lo ejecuta antes de ProviderSeeder cuando los
 * archivos están en el equipo (sourcesExist); también se puede correr a mano:
 * php artisan db:seed --class=ProviderHistorySeeder
 *
 * - Cada fila es una versión Aprobada del año (fecha de actualización = creación y aprobación),
 *   solo como histórico: no se vuelve la vigente ni cambia la situación del proveedor (sigue
 *   básico hasta que se cargue o diligencie el formato de 2026). Se consulta en "Ver años".
 * - Solo se toman los datos que pide el formato: tipo de persona, identificación, nombre,
 *   contacto y ubicación, representante legal, actividad y los cuatro contactos. Se descartan
 *   impacto, evaluaciones, seguimiento y observaciones internas. Los socios no se cargan: el
 *   archivo no trae su porcentaje de participación, obligatorio en el formato.
 * - Los proveedores que aún no existen se crean como básicos con los datos de su año más
 *   reciente y vinculación administrativa (Activa o Inactiva según la columna ESTADO).
 * - Es idempotente: omite el año que el proveedor ya tenga cargado.
 *
 * Columnas que lee (primera hoja de cada archivo, encabezados en MAYÚSCULA con espacios normalizados):
 * columna A = fecha de actualización, NIT O CEDULA, PROVEEDOR, TIPO DE PROVEEDOR, DIRECCION,
 * TELEFONO(S), CIUDAD/BARRIO, ACTIVIDAD, EMAIL (RL), NOMBRE REPRESENTANTE LEGAL/GERENTE GENERAL,
 * CEDULA (RL) o CEDULA REPRESENTANTE LEGAL, ESTADO, CONDICION DE PAGO y las columnas de CONTACTS.
 * Todo corre en una transacción: si algo falla no queda la carga a medias.
 */
final class ProviderHistorySeeder extends Seeder
{
    /**
     * Año del histórico => ruta relativa a la raíz del proyecto (doc/ está fuera de git).
     *
     * @var array<int, string>
     */
    private const FILES = [
        2024 => 'doc/proveedores/Administrativos 2024.xlsx',
        2025 => 'doc/proveedores/Administrativos 2025.xlsx',
    ];

    /**
     * Ciudad del archivo (texto libre, incluidas sus variantes y errores de digitación) → código DANE
     * del municipio. Una ciudad que no esté aquí deja el municipio y el departamento vacíos.
     */
    private const CITIES = [
        'MONTERIA' => '23001', 'BOGOTA' => '11001', 'BOGOTA D.C.' => '11001', 'BOGOTA D.C' => '11001',
        'MEDELLIN' => '05001', 'PEREIRA' => '66001', 'PEREIRA/RISARALDA' => '66001', 'RISARALDA' => '66001',
        'CARTAGENA' => '13001', 'COTA - CUNDINAMARCA' => '25214', 'MANIZALEZ' => '17001', 'MANIZALES' => '17001',
        'SAN PELAYO' => '23686', 'CALI' => '76001', 'VILLA DE LEYVA' => '15407', 'BUCARAMANGA' => '68001',
    ];

    /**
     * Cada rol de contacto del formato con los encabezados del archivo de donde salen su nombre,
     * teléfono y correo. El archivo no trae el jefe comercial (SalesManager) ni el cargo de los
     * contactos (job_title queda en ProviderVersionContact::DEFAULT_JOB_TITLE = "No informado").
     *
     * @var array<int, array{role: ProviderContactRole, name: string, phone: string, email: string}>
     */
    private const CONTACTS = [
        ['role' => ProviderContactRole::SalesRepresentative, 'name' => 'REPRESENTANTE DE VENTAS', 'phone' => 'TELEFONO (RV)', 'email' => 'EMAIL (RV)'],
        ['role' => ProviderContactRole::Billing, 'name' => 'FACTURACION', 'phone' => 'TELEFONO (F)', 'email' => 'EMAIL (F)'],
        ['role' => ProviderContactRole::TechnicalDirector, 'name' => 'DIRECTOR TECNICO', 'phone' => 'TELEFONO (DT)', 'email' => 'EMAIL (DT)'],
        ['role' => ProviderContactRole::Collections, 'name' => 'CONTACTO CARTERA', 'phone' => 'TELEFONO (CARTERA)', 'email' => 'EMAIL (CARTERA)'],
    ];

    /**
     * Contadores del resumen de consola: proveedores creados, versiones cargadas y años omitidos.
     *
     * @var array<string, int>
     */
    private array $stats = ['providers' => 0, 'versions' => 0, 'skipped' => 0];

    /** Los archivos del histórico están en este equipo (carpeta doc/, fuera de git). */
    public static function sourcesExist(): bool
    {
        foreach (self::FILES as $file) {
            if (! is_file(base_path($file))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lee los dos archivos (fuera de la transacción) y luego crea proveedores faltantes y versiones.
     * Si una identificación aparece en 2024 y 2025, el proveedor nuevo toma los datos de 2025
     * (FILES va en orden ascendente y la última fila leída gana).
     */
    public function run(): void
    {
        $rows = [];
        foreach (self::FILES as $year => $file) {
            $rows[$year] = $this->readRows(base_path($file), $year);
        }

        DB::transaction(function () use ($rows): void {
            // El año más reciente define los datos básicos de los proveedores que se crean.
            $latest = [];
            foreach ($rows as $yearRows) {
                foreach ($yearRows as $row) {
                    $latest[$row['identification']] = $row;
                }
            }

            $providers = [];
            foreach ($latest as $identification => $row) {
                $providers[$identification] = Provider::withTrashed()->where('identification', $identification)->first()
                    ?? $this->createProvider($row);
            }

            foreach ($rows as $year => $yearRows) {
                foreach ($yearRows as $row) {
                    $this->createVersion($providers[$row['identification']], $row, $year);
                }
            }
        });

        $this->command->info("Histórico FO-300-01: {$this->stats['providers']} proveedores creados, {$this->stats['versions']} versiones cargadas, {$this->stats['skipped']} años ya existentes omitidos.");
    }

    /**
     * Filas del archivo normalizadas con solo los datos que usa el formato.
     *
     * Se omite la fila sin fecha en la columna A, sin nombre o con identificación de menos de 5 dígitos
     * (totales y notas del archivo). La identificación y el nombre toman solo la primera línea de la
     * celda (el archivo trae a veces el DV u otros datos en una segunda línea). Tipo de persona: el
     * texto de TIPO DE PROVEEDOR contiene "NATURAL" → natural con cédula; si no → jurídica con NIT.
     *
     * La fecha no se compara con el año del archivo: una fecha de otro año en el archivo de 2024 crea
     * la versión en ese otro año.
     *
     * @return list<array<string, mixed>>
     */
    private function readRows(string $path, int $year): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("No existe el archivo {$path}");
        }

        $data = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
        $headers = array_map(fn ($header): string => mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $header))), array_shift($data) ?? []);
        $municipalities = GeographicLocation::query()->where('level', GeographicLevel::City)->get(['id', 'code', 'parent_id'])->keyBy('code');
        $rows = [];

        foreach ($data as $raw) {
            $r = [];
            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $r[$header] = $raw[$index] ?? null;
                }
            }

            $identification = $this->digits(explode("\n", (string) ($r['NIT O CEDULA'] ?? ''))[0]);
            $date = $this->date($raw[0] ?? null);
            $name = $this->clean(explode("\n", (string) ($r['PROVEEDOR'] ?? ''))[0]);

            // Filas sin identificación o sin fecha de actualización: totales o notas del archivo.
            if ($identification === null || strlen($identification) < 5 || $date === null || $name === null) {
                continue;
            }

            $type = mb_strtoupper((string) $r['TIPO DE PROVEEDOR']);

            // Fila corrida de columnas (VILLADIEGO, 2024): la dirección quedó en el tipo y el teléfono en la ciudad.
            if (! str_contains($type, 'PERSO')) {
                $r = array_merge($r, [
                    'DIRECCION' => $r['TIPO DE PROVEEDOR'], 'TELEFONO(S)' => $r['CIUDAD/BARRIO'], 'CIUDAD/BARRIO' => null,
                    'CONDICION DE PAGO' => $r['DIRECCION'], 'EMAIL (RL)' => $r['NOMBRE REPRESENTANTE LEGAL/GERENTE GENERAL'] ?? null,
                ]);
                // Sin tipo, se deduce: hasta 10 dígitos que no empiezan por 8 o 9 = cédula (natural);
                // los NIT de empresa en Colombia empiezan por 8 o 9 (ej. 900123456 → jurídica).
                $type = strlen($identification) <= 10 && ! in_array($identification[0], ['8', '9'], true) ? 'PERSONA NATURAL' : 'PERSONA JURIDICA';
            }

            $natural = str_contains($type, 'NATURAL');
            // Ciudad en mayúscula y sin tilde en la A ("Montería" → "MONTERIA") → código DANE → municipio.
            $municipality = $municipalities[self::CITIES[mb_strtoupper(trim(str_replace(['Á', 'á'], 'A', (string) $r['CIUDAD/BARRIO'])))] ?? ''] ?? null;

            // Solo se guarda el contacto que trae al menos nombre, teléfono o correo válidos.
            $contacts = [];
            foreach (self::CONTACTS as $contact) {
                $values = [
                    'role' => $contact['role'],
                    'name' => $this->limit($this->clean($r[$contact['name']] ?? null), 150),
                    'phone' => $this->phone($r[$contact['phone']] ?? null),
                    'email' => $this->email($r[$contact['email']] ?? null),
                ];
                if ($values['name'] !== null || $values['phone'] !== null || $values['email'] !== null) {
                    $contacts[] = $values;
                }
            }

            $rows[] = [
                'identification' => $identification,
                'date' => $date,
                'person_type' => $natural ? PersonType::Natural : PersonType::Legal,
                'document_type' => $natural ? IdentityDocumentType::CitizenshipCard : IdentityDocumentType::Nit,
                'name' => $this->limit($name, 255),
                'email' => $this->email($r['EMAIL (RL)'] ?? null),
                'phone' => $this->limit($this->clean($r['TELEFONO(S)'] ?? null), 50),
                'address' => $this->limit($this->clean($r['DIRECCION'] ?? null), 255),
                'municipality_id' => $municipality?->id,
                'department_id' => $municipality?->parent_id,
                'activity' => $this->limit($this->clean($r['ACTIVIDAD'] ?? null), 255),
                // Representante legal solo para persona jurídica (en la natural es la misma persona).
                'legal_representative_name' => $natural ? null : $this->limit($this->clean($r['NOMBRE REPRESENTANTE LEGAL/GERENTE GENERAL'] ?? null), 255),
                'legal_representative_identification' => $natural ? null : $this->digits($this->clean($r['CEDULA (RL)'] ?? $r['CEDULA REPRESENTANTE LEGAL'] ?? null)),
                'contacts' => $contacts,
                'status' => mb_strtoupper(trim((string) ($r['ESTADO'] ?? ''))),
                'payment' => mb_strtoupper(trim((string) ($r['CONDICION DE PAGO'] ?? ''))),
                'file' => "Administrativos {$year}",
            ];
        }

        return $rows;
    }

    /**
     * Proveedor básico con los datos de su año más reciente y vinculación administrativa.
     *
     * Condición de pago de la columna CONDICION DE PAGO: "CONTADO" → Contado/Contado; contiene "30" →
     * Crédito a 30 días; empieza por "CREDITO" → Crédito sin plazo; otro texto → vacío. La vinculación
     * queda Inactiva solo si ESTADO = "INACTIVO" y se toma como aprobada en la fecha de actualización.
     *
     * @param  array<string, mixed>  $row
     */
    private function createProvider(array $row): Provider
    {
        $provider = Provider::create([
            'person_type' => $row['person_type'],
            'document_type' => $row['document_type'],
            'identification' => $row['identification'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'address' => $row['address'],
            'municipality_id' => $row['municipality_id'],
            'contact_name' => $this->salesRepresentative($row['contacts']),
        ]);

        [$condition, $term] = match (true) {
            $row['payment'] === 'CONTADO' => ['Contado', 'Contado'],
            str_contains($row['payment'], '30') => ['Crédito', '30 días'],
            str_starts_with($row['payment'], 'CREDITO') => ['Crédito', null],
            default => [null, null],
        };

        ProviderLinkage::create([
            'provider_id' => $provider->id,
            'scope' => ProviderScope::Administrative,
            'status' => $row['status'] === 'INACTIVO' ? ProviderLinkageStatus::Inactive : ProviderLinkageStatus::Active,
            'payment_condition' => $condition,
            'payment_term' => $term,
            'approved_at' => $row['date'],
        ]);

        $this->stats['providers']++;

        return $provider;
    }

    /**
     * Versión Aprobada del año, solo histórico (no es la vigente del proveedor).
     *
     * Número = mayor número del proveedor (incluidas eliminadas) + 1; ej. sin versiones → 1, con la 1 → 2.
     * Nunca es PEP y su riesgo sale de PersonType::riskLevel(false): natural = Medio, jurídica = Bajo.
     * No toca current_version_id ni next_update_on: el proveedor sigue básico.
     *
     * @param  array<string, mixed>  $row
     */
    private function createVersion(Provider $provider, array $row, int $year): void
    {
        if ($provider->hasVersionInYear($year)) {
            $this->stats['skipped']++;

            return;
        }

        /** @var CarbonImmutable $date */
        $date = $row['date'];
        $version = new ProviderVersion([
            'number' => (int) $provider->versions()->withTrashed()->max('number') + 1,
            'request_type' => ProviderRequestType::Update,
            'status' => ProviderVersionStatus::Approved,
            'person_type' => $row['person_type'],
            'document_type' => $row['document_type'],
            'identification' => $row['identification'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'address' => $row['address'],
            'department_id' => $row['department_id'],
            'municipality_id' => $row['municipality_id'],
            'country_id' => GeographicLocation::colombiaId(),
            'economic_activity_description' => $row['activity'],
            'legal_representative_name' => $row['legal_representative_name'],
            'legal_representative_document_type' => $row['legal_representative_identification'] ? IdentityDocumentType::CitizenshipCard : null,
            'legal_representative_identification' => $row['legal_representative_identification'],
            'is_pep' => false,
            'risk_level' => $row['person_type']->riskLevel(false),
            'submitted_at' => $date,
            'verification_observations' => "Histórico cargado del archivo «{$row['file']}» del sistema anterior (formato físico).",
            'approved_at' => $date,
        ]);
        $version->provider_id = $provider->id;
        // La fecha de la actualización ubica la versión en su año (cajas por año y regla anual).
        $version->created_at = $date;
        $version->save();

        foreach ($row['contacts'] as $contact) {
            $version->contacts()->create($contact);
        }

        $this->stats['versions']++;
    }

    /**
     * Nombre del representante de ventas, contacto principal del proveedor básico.
     *
     * @param  list<array{role: ProviderContactRole, name: ?string, phone: ?string, email: ?string}>  $contacts
     */
    private function salesRepresentative(array $contacts): ?string
    {
        foreach ($contacts as $contact) {
            if ($contact['role'] === ProviderContactRole::SalesRepresentative) {
                return $contact['name'];
            }
        }

        return null;
    }

    /**
     * Texto con espacios y saltos de línea reducidos a uno; null si queda vacío o es un "sin dato" del
     * archivo (N/A, NA, N7, XXX, NO, NO REGISTRA, NO APLICA, DESIGNACION).
     */
    private function clean(mixed $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return in_array(mb_strtoupper($value), ['', 'N/A', 'NA', 'N7', 'XXX', 'NO', 'NO REGISTRA', 'NO APLICA', 'DESIGNACION'], true) ? null : $value;
    }

    /** Solo los dígitos ("900.123.456-7" → "9001234567"); null si no hay ninguno. */
    private function digits(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /** Primer correo válido (el archivo trae a veces dos separados por "/" o valores corridos), en minúscula y máximo 150 caracteres. */
    private function email(mixed $value): ?string
    {
        foreach (preg_split('/[\s\/;,]+/', (string) $this->clean($value)) ?: [] as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                return mb_strtolower($this->limit($candidate, 150) ?? '');
            }
        }

        return null;
    }

    /** Teléfono con al menos 7 dígitos (descarta valores corridos de columna). */
    private function phone(mixed $value): ?string
    {
        $phone = $this->clean($value);

        return $phone !== null && strlen((string) $this->digits($phone)) >= 7 ? $this->limit($phone, 50) : null;
    }

    /**
     * Fecha de actualización: número de serie de Excel o texto m/d/Y (formato de EE. UU. del archivo),
     * siempre a las 12:00 para que un cambio de zona horaria no la mueva de día.
     * Solo se acepta la serie entre 30000 y 60000 (≈ 1982-02-18 a 2064-04-08): números menores o mayores
     * son otros datos de la columna A (consecutivos, totales) y la fila se omite.
     */
    private function date(mixed $value): ?CarbonImmutable
    {
        if (is_numeric($value) && $value > 30000 && $value < 60000) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->setTime(12, 0);
        }

        $text = trim((string) $value);

        return preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $text) ? CarbonImmutable::createFromFormat('m/d/Y H:i', $text.' 12:00') ?: null : null;
    }

    /** Recorta al largo de la columna de destino (conteo multibyte, no corta tildes a la mitad). */
    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
