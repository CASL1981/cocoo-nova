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
use App\Models\EconomicActivity;
use App\Models\GeographicLocation;
use App\Models\Provider;
use App\Models\ProviderLegacyUpdate;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Models\ProviderVersionContact;
use App\Models\ProviderVersionShareholder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Models\EvaluationCriterion;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Proveedores desde database/DB.xlsx (decisión del usuario del 2026-11-17): reemplaza a la carga de
 * proveedores básicos del sistema anterior y a la carga manual de la plantilla de 2026. Corre con
 * migrate:fresh --seed.
 *
 * Hojas (mismos encabezados de la plantilla «carga-inicial-proveedores 2», enlazadas por la
 * identificación del proveedor): providers, provider_version_contacts, provider_version_shareholders y
 * provider_version_pep_relatives. Incluye a COODESCOR y a los proveedores básicos que no venían en la
 * plantilla (sin fecha de actualización 2026).
 *
 * - La hoja manda en los datos básicos (correo, teléfono, dirección, municipio, contacto) y en la
 *   condición y plazo de pago: una celda vacía no borra el dato existente. Crea los proveedores nuevos.
 * - Estado del proveedor: Activo y En evaluación → vinculación Activa; Inactivo → Inactiva; vacío
 *   conserva el estado actual (un proveedor nuevo queda Activo).
 * - Fecha de actualización 2026: versión Aprobada de ese año que pasa a ser la VIGENTE (el proveedor
 *   deja de ser básico; próxima actualización = fecha + 12 meses). Sin fecha 2026 queda básico.
 * - Contactos, accionistas y familiares PEP: en cada ejecución se reemplazan en ese formato 2026 por
 *   los de las hojas (ver syncLines). Contactos: el rol fijo viene en "estructura_formato" y el cargo
 *   del funcionario en "cargo"; si se repite el rol gana la última fila (la revisada); sin cargo se
 *   toma el de la columna de novedad ("campo llamado 'X'") o "No informado". No hay información
 *   financiera, PEP ni declaraciones: quedan vacías (formato físico revisado).
 * - Fechas 2023 a 2025 de años sin versión en el sistema: años informativos (provider_legacy_updates).
 *   Si se usa el histórico 2024-2025 (ProviderHistorySeeder), debe correr ANTES que este seeder.
 * - Columna opcional "criterio_evaluacion": descripción del criterio FO-400-37 de la vinculación administrativa
 *   (EvaluationCriterionSeeder corre antes); vacía conserva el actual.
 * - Columna "tipo_proveedor" (2026-12-17): "Comercial" crea o actualiza la vinculación COMERCIAL con
 *   segmento_comercial, condicion_pago_comercial y plazo_pago_comercial; cualquier otro valor (o vacío) es la
 *   administrativa, como antes. Un proveedor de ambos procesos va en dos filas, una por tipo (sus contactos y
 *   accionistas se suman: si un rol se repite gana la última fila). Las filas comerciales salen de
 *   doc/proveedores/BASE DE DATOS DE PROVEEDORES - COMPRAS COMERCIAL.xlsx (revisión en
 *   doc/proveedores/carga-proveedores-comerciales.xlsx, hoja REVISION).
 * - Es idempotente: no repite la versión 2026 ni los años informativos ya cargados.
 *
 * Columnas de la hoja providers: identificacion, nombre_razon_social, tipo_persona (Natural/Jurídica),
 * tipo_documento, correo, telefono, direccion, municipio ("23001 - Montería"), pais ("CO - Colombia"),
 * ciiu ("7020 - …"), descripcion_actividad, representante_legal, tipo_documento_rl, identificacion_rl,
 * estado_proveedor, condicion_pago_administrativo, plazo_pago_administrativo, fecha_vinculacion,
 * actualizacion_2023 … actualizacion_2026 y criterio_evaluacion (opcional).
 * La fila sin dígitos en identificacion se omite. Todo corre en una transacción; las filas que no se
 * cargan se informan al final por consola (no detienen la siembra).
 */
final class ProviderSeeder extends Seeder
{
    /** Marca de las versiones 2026 de esta carga (en verification_observations), para sincronizarlas. */
    private const SOURCE = 'carga inicial de proveedores 2026';

    /** Hoja de DB.xlsx => nombre de la hoja en los mensajes. */
    private const SHEETS = [
        'providers' => 'providers',
        'contacts' => 'provider_version_contacts',
        'shareholders' => 'provider_version_shareholders',
        'relatives' => 'provider_version_pep_relatives',
    ];

    /** Año del formato vigente que trae la plantilla (columna actualizacion_2026). */
    private const YEAR = 2026;

    /**
     * Contadores del resumen de consola.
     *
     * @var array<string, int>
     */
    private array $stats = ['created' => 0, 'updated' => 0, 'current' => 0, 'legacy' => 0, 'contacts' => 0, 'shareholders' => 0, 'relatives' => 0];

    /** @var list<string> Filas que no se cargaron, para revisarlas en el archivo. */
    private array $warnings = [];

    /** @var array<string, int> Municipio por código DANE. */
    private array $cities = [];

    /**
     * Por cada fila de providers: guarda el proveedor, su vinculación administrativa y los años
     * informativos; crea el FO-300-01 2026 si trae fecha y aún no tiene versión ese año, y sincroniza
     * contactos, accionistas y familiares PEP en el formato 2026 de esta carga. Las hojas hijas se
     * agrupan por identificación del proveedor (solo dígitos).
     */
    public function run(): void
    {
        $providers = DatabaseWorkbook::rows(self::SHEETS['providers']);
        $contacts = $this->groupBy(DatabaseWorkbook::rows(self::SHEETS['contacts']), 'identificacion');
        $shareholders = $this->groupBy(DatabaseWorkbook::rows(self::SHEETS['shareholders']), 'identificacion_proveedor');
        $relatives = $this->groupBy(DatabaseWorkbook::rows(self::SHEETS['relatives']), 'identificacion_proveedor');

        $this->cities = GeographicLocation::query()->where('level', GeographicLevel::City)->pluck('id', 'code')->map(fn ($id) => (int) $id)->all();

        // Hojas enlazadas a una identificación que no está en la hoja Proveedores: se informan.
        $known = array_filter(array_map(fn (array $row): ?string => $this->digits($row['identificacion']), $providers));
        foreach ([self::SHEETS['contacts'] => $contacts, self::SHEETS['shareholders'] => $shareholders, self::SHEETS['relatives'] => $relatives] as $name => $groups) {
            foreach (array_diff(array_keys($groups), $known) as $orphan) {
                $this->warnings[] = "Hoja {$name}: la identificación {$orphan} no está en la hoja providers; no se cargó.";
            }
        }

        DB::transaction(function () use ($providers, $contacts, $shareholders, $relatives): void {
            foreach ($providers as $line => $row) {
                $identification = $this->digits($row['identificacion']);

                if ($identification === null) {
                    continue;
                }

                // Un proveedor nuevo sin nombre no se puede crear: se informa la fila en vez de fallar en la base.
                if ($this->clean($row['nombre_razon_social'] ?? null) === null
                    && ! Provider::withTrashed()->where('identification', $identification)->exists()) {
                    $this->warnings[] = "Hoja providers, fila {$line}: el proveedor {$identification} no tiene nombre o razón social; no se cargó.";

                    continue;
                }

                $rowContacts = $this->contacts($contacts[$identification] ?? []);
                $provider = $this->saveProvider($identification, $row, $rowContacts);
                $this->saveLinkage($provider, $row, $this->scope($row));
                $this->saveLegacyYears($provider, $row);

                // La fecha no se valida contra YEAR: una fecha de otro año en esta columna crea la versión en ese año.
                $date = $this->date($row['actualizacion_'.self::YEAR] ?? null);
                if ($date !== null && ! $provider->hasVersionInYear(self::YEAR)) {
                    $this->createCurrentVersion($provider, $row, $date);
                }

                // Contactos, accionistas y familiares PEP se sincronizan con el archivo en el formato 2026 de esta carga
                // (marcado con SOURCE): un formato 2026 diligenciado en la aplicación nunca se toca.
                $version = $provider->versions()->whereYear('created_at', self::YEAR)
                    ->where('verification_observations', 'like', '%'.self::SOURCE.'%')->first();

                if ($version !== null) {
                    $this->syncLines($version, $rowContacts, $shareholders[$identification] ?? [], $relatives[$identification] ?? []);
                } elseif (isset($shareholders[$identification]) || isset($relatives[$identification])) {
                    $this->warnings[] = "Accionistas o familiares PEP de {$identification} no cargados: el proveedor no tiene fecha de actualización 2026.";
                }
            }
        });

        $this->command->info("Proveedores desde DB.xlsx: {$this->stats['created']} proveedores creados, {$this->stats['updated']} actualizados, "
            ."{$this->stats['current']} FO-300-01 2026 vigentes, {$this->stats['contacts']} contactos, {$this->stats['shareholders']} accionistas, {$this->stats['relatives']} familiares PEP, "
            ."{$this->stats['legacy']} años informativos.");

        foreach ($this->warnings as $warning) {
            $this->command->warn($warning);
        }
    }

    /**
     * Crea el proveedor o actualiza sus datos básicos con lo que trae el archivo (vacío no borra).
     *
     * Busca por identificación incluidos los eliminados (no los restaura). Nombre, tipo de persona y
     * tipo de documento solo se fijan al crear (tipo de documento vacío o desconocido = NIT); después
     * los cambia la versión vigente. contact_name = nombre del representante de ventas de los contactos.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array{role: ProviderContactRole, name: ?string, job_title: string, phone: ?string, email: ?string}>  $contacts
     */
    private function saveProvider(string $identification, array $row, array $contacts): Provider
    {
        $provider = Provider::withTrashed()->where('identification', $identification)->first();
        $basic = array_filter([
            'email' => $this->email($row['correo']),
            'phone' => $this->limit($this->clean($row['telefono']), 50),
            'address' => $this->limit($this->clean($row['direccion']), 255),
            'municipality_id' => $this->city($row['municipio']),
            'contact_name' => $this->salesRepresentative($contacts),
        ], fn ($value) => $value !== null);

        if ($provider === null) {
            $this->stats['created']++;

            return Provider::create([
                'identification' => $identification,
                'name' => $this->limit($this->clean($row['nombre_razon_social']), 255),
                'person_type' => $this->personType($row),
                'document_type' => $this->documentType($row['tipo_documento']) ?? IdentityDocumentType::Nit,
                ...$basic,
            ]);
        }

        $provider->fill($basic)->save();
        $this->stats['updated']++;

        return $provider;
    }

    /**
     * Proceso de la fila según tipo_proveedor: "Comercial" (sin distinguir mayúsculas) = comercial; lo demás,
     * incluido vacío, = administrativo (las filas de la plantilla original dicen "Administrativo").
     *
     * @param  array<string, mixed>  $row
     */
    private function scope(array $row): ProviderScope
    {
        return mb_strtolower((string) $this->clean($row['tipo_proveedor'] ?? null)) === 'comercial'
            ? ProviderScope::Commercial
            : ProviderScope::Administrative;
    }

    /**
     * Vinculación del proceso de la fila (una por proveedor y alcance, incluidas eliminadas). Estado según
     * estado_proveedor (ver clase); condición, plazo, criterio (administrativa) y segmento (comercial) solo
     * se escriben si traen valor. approved_at se fija una sola vez: fecha_vinculacion o, si falta, el momento
     * de la carga.
     *
     * @param  array<string, mixed>  $row
     */
    private function saveLinkage(Provider $provider, array $row, ProviderScope $scope): void
    {
        $commercial = $scope === ProviderScope::Commercial;
        $linkage = ProviderLinkage::withTrashed()->firstOrNew(['provider_id' => $provider->id, 'scope' => $scope]);
        $status = match (mb_strtolower((string) $this->clean($row['estado_proveedor']))) {
            'activo', 'en evaluación', 'en evaluacion' => ProviderLinkageStatus::Active,
            'inactivo' => ProviderLinkageStatus::Inactive,
            default => $linkage->exists ? $linkage->status : ProviderLinkageStatus::Active,
        };

        $linkage->fill(array_filter($commercial ? [
            'status' => $status,
            'commercial_segment' => $this->clean($row['segmento_comercial'] ?? null),
            'payment_condition' => $this->clean($row['condicion_pago_comercial'] ?? null),
            'payment_term' => $this->clean($row['plazo_pago_comercial'] ?? null),
        ] : [
            'status' => $status,
            'payment_condition' => $this->clean($row['condicion_pago_administrativo']),
            'payment_term' => $this->clean($row['plazo_pago_administrativo']),
            'evaluation_criterion_id' => $this->criterionId($row),
        ], fn ($value) => $value !== null));

        $linkage->approved_at ??= $this->date($row['fecha_vinculacion']) ?? now();
        $linkage->save();
    }

    /**
     * Criterio de evaluación FO-400-37 de la columna opcional "criterio_evaluacion" (descripción, sin distinguir
     * mayúsculas). Vacío o inexistente: se conserva el actual y el proveedor queda "Sin criterio" hasta que se
     * asigne en Condiciones (es obligatorio en pantalla).
     *
     * @param  array<string, mixed>  $row
     */
    private function criterionId(array $row): ?int
    {
        $description = $this->clean($row['criterio_evaluacion'] ?? null);

        if ($description === null) {
            return null;
        }

        $id = EvaluationCriterion::query()->whereRaw('LOWER(description) = ?', [mb_strtolower((string) $description)])->value('id');

        if ($id === null) {
            $this->command->warn("providers: no existe el criterio de evaluación \"{$description}\"; se omite.");
        }

        return $id === null ? null : (int) $id;
    }

    /**
     * Fechas de 2023 a 2025 de años sin versión del formato: cajas informativas en el detalle.
     * Se descarta la fecha cuyo año no coincide con la columna (ej. 2024-05-10 en actualizacion_2023)
     * y el año que ya tiene versión (p. ej. cargada por ProviderHistorySeeder). Idempotente por proveedor + año.
     *
     * @param  array<string, mixed>  $row
     */
    private function saveLegacyYears(Provider $provider, array $row): void
    {
        foreach ([2023, 2024, 2025] as $year) {
            $date = $this->date($row["actualizacion_{$year}"] ?? null);

            if ($date === null || $date->year !== $year || $provider->hasVersionInYear($year)) {
                continue;
            }

            $legacy = ProviderLegacyUpdate::firstOrCreate(['provider_id' => $provider->id, 'year' => $year], ['updated_on' => $date->toDateString()]);
            $this->stats['legacy'] += $legacy->wasRecentlyCreated ? 1 : 0;
        }
    }

    /**
     * Versión Aprobada de 2026 que queda como la vigente del proveedor.
     *
     * - number = mayor número del proveedor (incluidas eliminadas) + 1; tipo Vinculación si es su
     *   primera versión, Actualización si ya tenía (ej. el histórico 2024-2025).
     * - Cada dato vacío en la hoja toma el del proveedor; país vacío o desconocido = Colombia; el
     *   departamento sale del padre del municipio.
     * - Sin PEP: riesgo = PersonType::riskLevel(false) (natural Medio, jurídica Bajo).
     * - Próxima actualización = fecha + Provider::UPDATE_PERIOD_MONTHS (12): 2026-03-15 → 2027-03-15.
     *
     * @param  array<string, mixed>  $row
     */
    private function createCurrentVersion(Provider $provider, array $row, CarbonImmutable $date): void
    {
        $personType = $this->personType($row);
        $natural = $personType === PersonType::Natural;
        $city = $this->city($row['municipio']);
        $hasVersions = $provider->versions()->withTrashed()->exists();

        $version = new ProviderVersion([
            'number' => (int) $provider->versions()->withTrashed()->max('number') + 1,
            'request_type' => $hasVersions ? ProviderRequestType::Update : ProviderRequestType::Linkage,
            'status' => ProviderVersionStatus::Approved,
            'person_type' => $personType,
            'document_type' => $this->documentType($row['tipo_documento']) ?? $provider->document_type,
            'identification' => $provider->identification,
            'name' => $this->limit($this->clean($row['nombre_razon_social']), 255) ?? $provider->name,
            'email' => $this->email($row['correo']) ?? $provider->email,
            'phone' => $this->limit($this->clean($row['telefono']), 50) ?? $provider->phone,
            'address' => $this->limit($this->clean($row['direccion']), 255) ?? $provider->address,
            'municipality_id' => $city ?? $provider->municipality_id,
            'department_id' => GeographicLocation::query()->whereKey($city ?? $provider->municipality_id)->value('parent_id'),
            'country_id' => $this->country($row['pais']) ?? GeographicLocation::colombiaId(),
            'economic_activity_id' => $this->activity($row['ciiu']),
            'economic_activity_description' => $this->limit($this->clean($row['descripcion_actividad']), 255),
            'legal_representative_name' => $natural ? null : $this->limit($this->clean($row['representante_legal']), 255),
            'legal_representative_document_type' => $natural ? null : $this->documentType($row['tipo_documento_rl']),
            'legal_representative_identification' => $natural ? null : $this->digits($row['identificacion_rl']),
            'is_pep' => false,
            'risk_level' => $personType->riskLevel(false),
            'submitted_at' => $date,
            'verification_observations' => 'Cargado en la '.self::SOURCE.' (DB.xlsx, formato físico revisado); sin información financiera, PEP ni declaraciones.',
            'approved_at' => $date,
        ]);
        $version->provider_id = $provider->id;
        $version->created_at = $date;
        $version->save();

        // Igual que la aprobación del flujo: la versión pasa a ser la vigente del proveedor.
        $provider->update([
            'current_version_id' => $version->id,
            'person_type' => $version->person_type,
            'document_type' => $version->document_type,
            'name' => $version->name,
            'email' => $version->email,
            'phone' => $version->phone,
            'address' => $version->address,
            'municipality_id' => $version->municipality_id,
            'risk_level' => $version->risk_level,
            'is_pep' => false,
            // Sin desbordar el mes, igual que ProviderWorkflow::finalize(): 29/02/2028 → 28/02/2029.
            'next_update_on' => $date->addMonthsNoOverflow(Provider::UPDATE_PERIOD_MONTHS)->toDateString(),
        ]);

        $this->stats['current']++;
    }

    /**
     * Reemplaza los contactos, accionistas y familiares PEP del formato 2026 por los del archivo, con las
     * reglas del formato: accionistas solo en persona jurídica, documento válido, participación
     * entre 5 % y 100 % y total sin superar 100 %. Las filas que no cumplen se informan.
     *
     * @param  list<array{role: ProviderContactRole, name: ?string, job_title: string, phone: ?string, email: ?string}>  $contacts
     * @param  list<array<string, mixed>>  $shareholders
     * @param  list<array<string, mixed>>  $relatives
     */
    private function syncLines(ProviderVersion $version, array $contacts, array $shareholders, array $relatives): void
    {
        $provider = $version->identification;
        $version->contacts()->delete();
        foreach ($contacts as $contact) {
            $version->contacts()->create($contact);
            $this->stats['contacts']++;
        }

        $version->shareholders()->delete();
        $version->pepRelatives()->delete();

        if ($version->person_type === PersonType::Natural && $shareholders !== []) {
            $this->warnings[] = "Accionistas de {$provider} omitidos: es persona natural.";
            $shareholders = [];
        }

        $allowed = array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forShareholders());
        // Suma de participaciones ya cargadas: 60 % + 30 % = 90 % se acepta; un tercero con 20 % (110 %) se
        // omite. Los 0,009 de holgura absorben redondeos (33,33 + 33,33 + 33,34).
        $total = 0.0;
        $asFractions = $this->sharesAreFractions($shareholders);

        foreach ($shareholders as $shareholder) {
            $name = $this->limit($this->clean($shareholder['nombre_razon_social']), 255);
            $identification = $this->documentNumber($shareholder['identificacion']);
            $type = $this->documentType($shareholder['tipo_documento']);
            $percentage = $this->percentage($shareholder['porcentaje_participacion'], $asFractions);
            $label = "Accionista de {$provider} «{$name}»";

            $problem = match (true) {
                $name === null || mb_strlen($name) < 3 => 'sin nombre',
                $identification === null => 'sin identificación',
                $type === null || ! in_array($type->value, $allowed, true) => "tipo de documento «{$shareholder['tipo_documento']}» no válido",
                $percentage === null => 'sin porcentaje de participación',
                $percentage < ProviderVersionShareholder::MIN_OWNERSHIP_PERCENTAGE => "participación de {$percentage} % (el formato solo registra 5 % o más)",
                $percentage > 100 || $total + $percentage > 100.009 => 'la participación total supera el 100 %',
                default => null,
            };

            if ($problem !== null) {
                $this->warnings[] = "{$label} omitido: {$problem}.";

                continue;
            }

            // El representante legal a veces viene como número en la columna del nombre.
            $representative = $this->clean($shareholder['representante_legal']);
            $representativeId = $this->documentNumber($shareholder['identificacion_rl']);
            if ($representative !== null && $representativeId === null && ctype_digit(str_replace(' ', '', $representative))) {
                [$representative, $representativeId] = [null, $this->documentNumber($representative)];
            }

            // Representante legal solo para accionistas con NIT (persona jurídica). Si le falta, se
            // carga igual (dato del formato físico) y se informa para completarlo en el sistema.
            if ($type !== IdentityDocumentType::Nit) {
                $representative = $representativeId = null;
            } elseif ($representative === null || $representativeId === null) {
                $this->warnings[] = "{$label}: es persona jurídica (NIT) y le falta el nombre o la cédula del representante legal.";
            }

            $version->shareholders()->create([
                'document_type' => $type->value,
                'identification' => $identification,
                'name' => $name,
                'legal_representative_name' => $this->limit($representative, 255),
                'legal_representative_identification' => $representativeId,
                'ownership_percentage' => $percentage,
            ]);
            $total += $percentage;
            $this->stats['shareholders']++;
        }

        // Familiares PEP: solo nombre y parentesco obligatorios; documento opcional.
        foreach ($relatives as $relative) {
            $name = $this->limit($this->clean($relative['nombres_apellidos']), 255);
            $relationship = $this->limit($this->clean($relative['parentesco']), 100);

            if ($name === null || $relationship === null) {
                $this->warnings[] = "Familiar PEP de {$provider} omitido: falta el nombre o el parentesco.";

                continue;
            }

            $version->pepRelatives()->create([
                'document_type' => $this->documentType($relative['tipo_documento'])?->value,
                'identification' => $this->documentNumber($relative['identificacion']),
                'name' => $name,
                'relationship' => $relationship,
            ]);
            $this->stats['relatives']++;
        }
    }

    /** Número de documento en mayúsculas, solo letras y dígitos, máximo 20 (documentos extranjeros: B83516955, CHE105923438). */
    private function documentNumber(mixed $value): ?string
    {
        $number = mb_strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $value));

        return $number === '' ? null : mb_substr($number, 0, 20);
    }

    /**
     * Contactos del formato por rol fijo ("estructura_formato"). Si el rol se repite gana la última
     * fila, que es la revisada contra el formato físico. El cargo es obligatorio (ver jobTitle).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{role: ProviderContactRole, name: ?string, job_title: string, phone: ?string, email: ?string}>
     */
    private function contacts(array $rows): array
    {
        // "representante de ventas" => SalesRepresentative…: la columna estructura_formato trae la etiqueta del rol.
        $byLabel = [];
        foreach (ProviderContactRole::cases() as $role) {
            $byLabel[mb_strtolower($role->label())] = $role;
        }

        $contacts = [];
        foreach ($rows as $row) {
            $role = $byLabel[mb_strtolower((string) $this->clean($row['estructura_formato'] ?? null))] ?? null;
            $contact = [
                'role' => $role,
                'name' => $this->limit($this->clean($row['nombre']), 150),
                'job_title' => $this->jobTitle($row),
                'phone' => $this->limit($this->clean($row['telefono']), 50),
                'email' => $this->email($row['correo']),
            ];

            // Se descarta la fila sin rol reconocido o sin nombre, teléfono ni correo; la clave por rol deja la última.
            if ($role !== null && ($contact['name'] ?? $contact['phone'] ?? $contact['email']) !== null) {
                $contacts[$role->value] = $contact;
            }
        }

        return array_values($contacts);
    }

    /**
     * Cargo del funcionario: la columna "cargo" sin las anotaciones que traiga ("… - NO SE DETALLA…");
     * si está vacía, el cargo que cita la columna de novedad ("un campo llamado 'GERENTE'", "aplica con
     * dos cargos: X y Y" → Y); si tampoco, "No informado".
     *
     * @param  array<string, mixed>  $row
     */
    private function jobTitle(array $row): string
    {
        $title = $this->clean(preg_replace('/\s*-\s*NO SE\b.*$/iu', '', (string) $row['cargo']));

        if ($title === null) {
            $note = (string) $this->clean($this->note($row));
            $patterns = [
                '/campo\s+llamad[ao]\s*[\'‘’"]?\s*(.+?)\s*(?:[\'‘’"]|\s+por\s+lo\b)/iu',
                '/dos\s+cargos:.*\s+y\s+(.+?)\.?$/iu',
            ];

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $note, $match) === 1) {
                    // "negocios0": el cero es un error de digitación de la comilla de cierre.
                    $title = $this->clean(preg_replace('/\d+$/', '', $match[1]));
                    break;
                }
            }
        }

        // Cargo en MAYÚSCULA y máximo 100 caracteres (largo de job_title).
        return $title === null ? ProviderVersionContact::DEFAULT_JOB_TITLE : (string) $this->limit(mb_strtoupper($title), 100);
    }

    /**
     * Columna de novedad (solo de control): su encabezado no es fijo, se busca por el prefijo.
     *
     * @param  array<string, mixed>  $row
     */
    private function note(array $row): mixed
    {
        foreach ($row as $header => $value) {
            if (str_starts_with(mb_strtolower((string) $header), 'novedad')) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Nombre del representante de ventas (contacto principal del proveedor básico); null si no hay.
     *
     * @param  list<array{role: ProviderContactRole, name: ?string, job_title: string, phone: ?string, email: ?string}>  $contacts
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
     * Agrupa las filas de una hoja hija por los dígitos de la columna indicada ("900.123.456" → "900123456");
     * las filas sin dígitos se descartan.
     *
     * @param  array<int, array<string, mixed>>  $rows  Filas por su número en Excel (DatabaseWorkbook::rows()).
     * @return array<string, list<array<string, mixed>>>
     */
    private function groupBy(array $rows, string $column): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = $this->digits($row[$column] ?? null);
            if ($key !== null) {
                $groups[$key][] = $row;
            }
        }

        return $groups;
    }

    /**
     * "Natural" (sin distinguir mayúsculas) = persona natural; cualquier otro valor o vacío = jurídica.
     *
     * @param  array<string, mixed>  $row
     */
    private function personType(array $row): PersonType
    {
        return mb_strtolower((string) $this->clean($row['tipo_persona'])) === 'natural' ? PersonType::Natural : PersonType::Legal;
    }

    /** Tipo de documento por su valor del enum en mayúscula (ej. "nit" → NIT); desconocido o vacío = null. */
    private function documentType(mixed $value): ?IdentityDocumentType
    {
        return IdentityDocumentType::tryFrom(mb_strtoupper((string) $this->clean($value)));
    }

    /** "23001 - Montería (Córdoba)" → id del municipio. */
    private function city(mixed $value): ?int
    {
        $code = $this->code($value);

        return $code === null ? null : ($this->cities[$code] ?? null);
    }

    /** "CO - Colombia" → id del país. */
    private function country(mixed $value): ?int
    {
        $code = $this->code($value);
        $id = $code === null ? null : GeographicLocation::query()->where('level', GeographicLevel::Country)->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** "7020 - Actividades…" → id de la actividad CIIU; completa ceros a la izquierda ("111" → "0111"). */
    private function activity(mixed $value): ?int
    {
        $code = $this->code($value);
        $id = $code === null ? null : EconomicActivity::query()->where('code', str_pad($code, 4, '0', STR_PAD_LEFT))->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Código antes del primer " - " de las listas de la plantilla ("CO - Colombia" → "CO"). */
    private function code(mixed $value): ?string
    {
        $text = $this->clean($value);

        return $text === null ? null : trim(explode(' - ', $text)[0]);
    }

    /**
     * Los porcentajes de un proveedor vienen como fracciones (celda con formato de porcentaje: 0.3 = 30 %) si
     * ninguno trae "%" y todos juntos suman hasta 1 (con holgura de redondeo). Se decide por proveedor
     * (2026-12-10) porque un 1 suelto es ambiguo: [1] = accionista único al 100 %; [60, 39, 1] = 60 %, 39 % y 1 %.
     * Ej.: [0.92, 0.08] → fracciones; [50, 50] → porcentajes; ["30%", 0.7] → porcentajes.
     *
     * @param  list<array<string, mixed>>  $shareholders
     */
    private function sharesAreFractions(array $shareholders): bool
    {
        $sum = 0.0;

        foreach ($shareholders as $shareholder) {
            $raw = (string) ($shareholder['porcentaje_participacion'] ?? '');
            $text = str_replace([',', ' '], ['.', ''], $raw);

            if (str_contains($raw, '%') || ! is_numeric($text)) {
                return false;
            }

            $sum += (float) $text;
        }

        return $sum > 0 && $sum <= 1.0001;
    }

    /**
     * "30%", "30" o 0.3 → 30.00. Coma decimal aceptada ("12,5" → 12.5). Con $asFractions (ver
     * sharesAreFractions()) el número sin "%" se multiplica por 100: 0.3 → 30 y 1 → 100; sin él se toma tal
     * cual: 1 → 1 (y lo rechaza el mínimo de 5 %). Texto no numérico → null.
     */
    private function percentage(mixed $value, bool $asFractions): ?float
    {
        $text = str_replace([',', '%', ' '], ['.', '', ''], (string) $value);

        if (! is_numeric($text)) {
            return null;
        }

        $number = (float) $text;

        return round($asFractions && ! str_contains((string) $value, '%') ? $number * 100 : $number, 2);
    }

    /** Texto con espacios reducidos a uno; null si queda vacío o es N/A, NA, NO REGISTRA o NO APLICA. */
    private function clean(mixed $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return in_array(mb_strtoupper($value), ['', 'N/A', 'NA', 'NO REGISTRA', 'NO APLICA'], true) ? null : $value;
    }

    /** Solo los dígitos (quita puntos, guiones y espacios); null si no hay ninguno. */
    private function digits(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /** Primer correo válido de la celda (separados por espacio, "/", ";" o ","), en minúscula y máximo 150. */
    private function email(mixed $value): ?string
    {
        foreach (preg_split('/[\s\/;,]+/', (string) $this->clean($value)) ?: [] as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                return mb_strtolower(mb_substr($candidate, 0, 150));
            }
        }

        return null;
    }

    /**
     * Fecha AAAA-MM-DD (texto) o número de serie de Excel, al mediodía (12:00 evita que la zona horaria
     * la cambie de día). Serie válida entre 30000 y 60000 (1982-02-18 a 2064-04-08); otra cosa = null.
     */
    private function date(mixed $value): ?CarbonImmutable
    {
        if (is_numeric($value) && $value > 30000 && $value < 60000) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->setTime(12, 0);
        }

        $text = trim((string) $value);

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $text) ? CarbonImmutable::parse(substr($text, 0, 10).' 12:00') : null;
    }

    /** Recorta al largo de la columna de destino (multibyte). */
    private function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
