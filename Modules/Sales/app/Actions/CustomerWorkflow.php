<?php

declare(strict_types=1);

namespace Modules\Sales\App\Actions;

use App\Actions\Signatures\RecordElectronicSignature;
use App\Enums\SignatureStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Sales\App\Enums\CustomerApprover;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;
use Modules\Sales\App\Support\CustomerApprovalRules;
use Modules\Sales\App\Support\CustomerNotices;

/**
 * Punto único del flujo del formato de clientes FO-300-14 / FO-300-36.
 *
 * Borrador → En verificación → (Cumplimiento si es PEP; todo asociado lo es) → En aprobación → Aprobada; rechazar o
 * devolver a Borrador desde cualquier revisión y "Corregir formato" para un rechazado. La autorización la decide
 * CustomerPolicy antes de llamar a estos métodos; aquí se validan los estados con bloqueo de fila para que dos
 * usuarios no avancen la misma versión a la vez.
 *
 * Firman con contraseña (RecordElectronicSignature): enviar, verificar, cumplimiento y la aprobación en el sistema.
 * La firma física de Gerencia solo se registra. Devolver y corregir anulan las firmas. Todos los métodos públicos
 * lanzan ValidationException (clave "version" salvo que se indique otra) cuando la versión cambió de estado o no
 * cumple la regla.
 */
final class CustomerWorkflow
{
    public function __construct(
        private readonly CustomerApprovalRules $rules,
        private readonly RecordElectronicSignature $signatures,
        private readonly CustomerNotices $notices,
    ) {}

    /**
     * Abre la actualización anual en Borrador: copia de la vigente o, sin vigente, de la última versión (rechazada de
     * un año anterior), con sus líneas, sin firmas, rechazo ni cifras financieras (son del año anterior). Un cliente
     * de la carga inicial sin formato digital abre su primer formato con los datos básicos.
     *
     * Número = mayor número existente (incluidas las eliminadas) + 1. Tipo: Actualización si alguna vez tuvo un
     * formato aprobado (Customer::hasApprovedForm), Vinculación si no. Lanza ValidationException si ya hay una versión
     * en trámite o una creada en el año en curso (una rechazada se corrige, no se reemplaza).
     */
    public function startUpdate(Customer $customer): CustomerVersion
    {
        return DB::transaction(function () use ($customer): CustomerVersion {
            $customer = Customer::query()->with('municipality')->lockForUpdate()->findOrFail($customer->id);

            if ($customer->openVersion()->exists()) {
                throw ValidationException::withMessages(['version' => 'El cliente ya tiene un formato en trámite.']);
            }

            if ($customer->hasVersionInYear(now()->year)) {
                throw ValidationException::withMessages(['version' => 'El cliente ya tiene el formato de '.now()->year.': solo se diligencia uno por año. Si fue rechazado, usa "Corregir formato".']);
            }

            $children = ['contacts', 'shareholders', 'pepRelatives', 'documents'];
            $requestType = $customer->hasApprovedForm() ? CustomerRequestType::Update : CustomerRequestType::Linkage;
            $number = (int) $customer->versions()->withTrashed()->max('number') + 1;
            $source = $customer->current_version_id !== null
                ? $customer->currentVersion()->with($children)->first()
                : $customer->versions()->with($children)->orderByDesc('number')->first();

            if ($source === null) {
                return $this->firstDraftFromBasicData($customer, $number, $requestType);
            }

            $draft = $source->replicate(['status', ...array_keys(CustomerVersion::REVIEW_RESET), ...CustomerVersion::REJECTION_FIELDS,
                ...CustomerVersion::FINANCIAL_FIELDS]);
            $draft->fill(['number' => $number, 'request_type' => $requestType, 'status' => CustomerVersionStatus::Draft])->save();

            foreach ($children as $relation) {
                foreach ($source->{$relation} as $child) {
                    $draft->{$relation}()->create($child->replicate(['customer_version_id'])->getAttributes());
                }
            }

            return $draft;
        });
    }

    /**
     * Primer formato de un cliente sin formato digital (carga inicial), con sus datos básicos. El riesgo es el del
     * tipo de persona sin PEP; un asociado es PEP (se recalcula al guardar el Borrador). El correo del cliente queda
     * como contacto de facturación electrónica.
     */
    private function firstDraftFromBasicData(Customer $customer, int $number, CustomerRequestType $requestType): CustomerVersion
    {
        $draft = $customer->versions()->create([
            'number' => $number,
            'request_type' => $requestType,
            'status' => CustomerVersionStatus::Draft,
            'person_type' => $customer->person_type,
            'document_type' => $customer->document_type,
            'identification' => $customer->identification,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'municipality_id' => $customer->municipality_id,
            'department_id' => $customer->municipality?->parent_id,
            'is_pep' => $customer->is_associate,
            'risk_level' => $customer->person_type->riskLevel($customer->is_associate),
        ]);

        if ($customer->email !== null) {
            $draft->contacts()->create(['role' => CustomerContactRole::Billing, 'email' => $customer->email]);
        }

        return $draft;
    }

    /**
     * Envía el Borrador a verificación. Exige las cuatro declaraciones obligatorias, la información financiera del año
     * y, si declaró relación con un PEP, al menos un familiar o relacionado marcado "Es PEP". Fija quién aprobará
     * (CustomerApprover según asociado y PEP), registra quién envió y firma el paso Envío.
     */
    public function submit(CustomerVersion $version, User $actor): CustomerVersion
    {
        $version = $this->transition($version, [CustomerVersionStatus::Draft], function (CustomerVersion $version) use ($actor): void {
            self::ensureCustomerDataComplete($version);

            $version->fill([
                'status' => CustomerVersionStatus::Verification,
                'approver' => CustomerApprover::for($version->customer->is_associate, $version->is_pep),
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
                'submitted_position' => $actor->positionName(),
            ]);
            $this->signatures->execute($version, SignatureStep::Submit, $actor);
        });

        $this->notices->pending($version);

        return $version;
    }

    /**
     * Lo que depende del cliente para enviar el formato: las cuatro declaraciones obligatorias, la información
     * financiera del año y, si declaró relación con un PEP, al menos un familiar o relacionado marcado "Es PEP". La
     * usan submit() y la firma del cliente desde su enlace (CustomerFormInvitations::sign).
     *
     * @throws ValidationException (clave "version") con lo que falta
     */
    public static function ensureCustomerDataComplete(CustomerVersion $version): void
    {
        if ($version->missingDeclarations() !== []) {
            throw ValidationException::withMessages(['version' => 'Para enviar el formato deben aceptarse las declaraciones de veracidad, tratamiento de datos, información recibida y origen de fondos.']);
        }

        if ($version->missingFinancialData()) {
            throw ValidationException::withMessages(['version' => 'Diligencia la información financiera del año (ingresos'.($version->isNatural() ? '' : ', activos, pasivos y patrimonio').') antes de enviar.']);
        }

        if ($version->has_pep_relationship && ! $version->pepRelatives()->where('is_pep', true)->exists()) {
            throw ValidationException::withMessages(['version' => 'Declaró relación con un PEP: agrégalo en el grupo familiar PEP marcando "Es PEP", con su cargo.']);
        }
    }

    /**
     * Firma de verificación (Auxiliar o Coordinador de Compras): un cliente PEP pasa al oficial de cumplimiento; los
     * demás a aprobación. Exige la fecha de consulta en listas restrictivas (no futura); observaciones opcionales.
     */
    public function verify(CustomerVersion $version, User $actor, ?string $observations, ?string $restrictiveListsCheckedOn): CustomerVersion
    {
        $checkedOn = self::restrictiveListsDate($restrictiveListsCheckedOn);

        $version = $this->transition($version, [CustomerVersionStatus::Verification], function (CustomerVersion $version) use ($actor, $observations, $checkedOn): void {
            $version->fill([
                'status' => $version->is_pep ? CustomerVersionStatus::Compliance : CustomerVersionStatus::Approval,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verified_position' => $actor->positionName(),
                'verification_observations' => $observations,
                'restrictive_lists_checked_on' => $checkedOn,
            ]);
            $this->signatures->execute($version, SignatureStep::Verify, $actor);
        });

        $this->notices->pending($version);

        return $version;
    }

    /** Verificación del oficial de cumplimiento (o su suplente) a un cliente PEP: pasa a En aprobación y firma. */
    public function certifyCompliance(CustomerVersion $version, User $actor, ?string $observations): CustomerVersion
    {
        $version = $this->transition($version, [CustomerVersionStatus::Compliance], function (CustomerVersion $version) use ($actor, $observations): void {
            $version->fill([
                'status' => CustomerVersionStatus::Approval,
                'compliance_by' => $actor->id,
                'compliance_at' => now(),
                'compliance_position' => $actor->positionName(),
                'compliance_observations' => $observations,
            ]);
            $this->signatures->execute($version, SignatureStep::Compliance, $actor);
        });

        $this->notices->pending($version);

        return $version;
    }

    /**
     * Aprobación en el sistema con firma: la Dirección Comercial o, con el modo "en el sistema", la Gerencia (PEP o,
     * por el Consejo, asociado: exige el número y la fecha del acta). La versión queda Aprobada y vigente.
     *
     * @param  array{number?: string|null, date?: string|null}  $minutes  Acta del Consejo (solo asociados).
     */
    public function approve(CustomerVersion $version, User $actor, ?string $observations, array $minutes = []): CustomerVersion
    {
        $version = $this->transition($version, [CustomerVersionStatus::Approval], function (CustomerVersion $version) use ($actor, $observations, $minutes): void {
            if (! $this->rules->canApproveInSystem($version, $actor)) {
                throw ValidationException::withMessages(['version' => 'Este formato no espera tu aprobación.']);
            }

            $version->fill([
                ...$this->councilMinutes($version, $minutes),
                'approved_by' => $actor->id,
                'approved_position' => $actor->positionName(),
                'approval_in_system' => true,
                'approval_signed_on' => today()->toDateString(),
                'approval_observations' => $observations,
            ]);
            $this->signatures->execute($version, SignatureStep::CustomerApproval, $actor);
            $this->finalize($version);
        });

        $this->notices->result($version);

        return $version;
    }

    /**
     * Registra la firma física de la Gerencia (modo "en físico"; PEP o asociado): fecha del papel no futura y, en un
     * asociado, el número y la fecha del acta. Con este registro el formato queda Aprobado y vigente. No genera firma
     * electrónica (la firma es en papel).
     *
     * @param  array{number?: string|null, date?: string|null}  $minutes
     */
    public function registerPhysicalApproval(CustomerVersion $version, User $actor, ?string $signedOn, ?string $observations, array $minutes = []): CustomerVersion
    {
        $date = self::pastDate($signedOn, 'approvalSignedOn', 'fecha de la firma de Gerencia');

        $version = $this->transition($version, [CustomerVersionStatus::Approval], function (CustomerVersion $version) use ($actor, $date, $observations, $minutes): void {
            if (! $this->rules->approvalIsPhysical($version)) {
                throw ValidationException::withMessages(['version' => 'La aprobación de este formato se firma en el sistema.']);
            }

            $version->fill([
                ...$this->councilMinutes($version, $minutes),
                'approved_by' => $actor->id,
                'approved_position' => $actor->positionName(),
                'approval_in_system' => false,
                'approval_signed_on' => $date,
                'approval_observations' => $observations,
            ]);
            $this->finalize($version);
        });

        $this->notices->result($version);

        return $version;
    }

    /**
     * Rechaza un formato en revisión con su motivo. Un cliente que nunca tuvo un formato aprobado queda Rechazado; uno
     * que ya estaba vinculado conserva su estado y su formato vigente.
     */
    public function reject(CustomerVersion $version, User $actor, string $reason): CustomerVersion
    {
        $version = $this->transition($version, [CustomerVersionStatus::Verification, CustomerVersionStatus::Compliance, CustomerVersionStatus::Approval],
            function (CustomerVersion $version) use ($actor, $reason): void {
                $version->fill(['status' => CustomerVersionStatus::Rejected, 'rejected_by' => $actor->id, 'rejected_at' => now(), 'rejection_reason' => $reason]);

                if ($version->customer->status === CustomerStatus::Pending) {
                    $version->customer->update(['status' => CustomerStatus::Rejected]);
                }
            });

        $this->notices->result($version);

        return $version;
    }

    /** Devuelve a Borrador un formato en revisión para corregirlo: anula las firmas y limpia la revisión. */
    public function returnToDraft(CustomerVersion $version): CustomerVersion
    {
        return $this->transition($version, [CustomerVersionStatus::Verification, CustomerVersionStatus::Compliance, CustomerVersionStatus::Approval],
            function (CustomerVersion $version): void {
                $this->signatures->voidAll($version);
                $version->fill(['status' => CustomerVersionStatus::Draft, ...CustomerVersion::REVIEW_RESET]);
            });
    }

    /**
     * Reabre en Borrador la última versión Rechazada (regla anual: no se crea otra ese año), con el mismo número; se
     * anulan sus firmas y el motivo del rechazo se conserva. Un cliente Rechazado vuelve a Pendiente.
     */
    public function correctRejected(CustomerVersion $version): CustomerVersion
    {
        return $this->transition($version, [CustomerVersionStatus::Rejected], function (CustomerVersion $version): void {
            $customer = $version->customer;

            if ($version->number !== (int) $customer->versions()->max('number') || $customer->openVersion()->exists()) {
                throw ValidationException::withMessages(['version' => 'Solo se corrige la última versión del cliente y sin otra en trámite.']);
            }

            $this->signatures->voidAll($version);
            $version->fill(['status' => CustomerVersionStatus::Draft, ...CustomerVersion::REVIEW_RESET]);

            if ($customer->status === CustomerStatus::Rejected) {
                $customer->update(['status' => CustomerStatus::Pending]);
            }
        });
    }

    /** Fecha de consulta en listas restrictivas 'Y-m-d': obligatoria y no futura (clave restrictiveListsCheckedOn). */
    public static function restrictiveListsDate(?string $value): string
    {
        return self::pastDate($value, 'restrictiveListsCheckedOn', 'fecha de consulta en listas restrictivas');
    }

    /** Fecha obligatoria, válida y no futura como 'Y-m-d'; ValidationException sobre $key. */
    private static function pastDate(?string $value, string $key, string $attribute): string
    {
        $validator = Validator::make([$key => $value], [$key => ['required', 'date', 'before_or_equal:today']], [], [$key => $attribute]);

        return CarbonImmutable::parse((string) $validator->validate()[$key])->toDateString();
    }

    /**
     * Acta del Consejo de Administración: obligatoria (número y fecha no futura) si aprueba el Consejo; en los demás
     * casos se descarta. Errores sobre minutesNumber / minutesDate.
     *
     * @param  array{number?: string|null, date?: string|null}  $minutes
     * @return array{council_minutes_number: string|null, council_minutes_date: string|null}
     */
    private function councilMinutes(CustomerVersion $version, array $minutes): array
    {
        if ($this->rules->approverFor($version) !== CustomerApprover::Council) {
            return ['council_minutes_number' => null, 'council_minutes_date' => null];
        }

        $data = Validator::make(
            ['minutesNumber' => trim((string) ($minutes['number'] ?? '')), 'minutesDate' => $minutes['date'] ?? null],
            ['minutesNumber' => ['required', 'string', 'max:30'], 'minutesDate' => ['required', 'date', 'before_or_equal:today']],
            [], ['minutesNumber' => 'número del acta', 'minutesDate' => 'fecha del acta'],
        )->validate();

        return [
            'council_minutes_number' => (string) $data['minutesNumber'],
            'council_minutes_date' => CarbonImmutable::parse((string) $data['minutesDate'])->toDateString(),
        ];
    }

    /**
     * La versión aprobada pasa a ser la vigente: resumen del cliente, estado Activo (si estaba Pendiente o Rechazado;
     * un Inactivo sigue Inactivo), fecha de vinculación si no tenía y próxima actualización = aprobación + 12 meses
     * sin desbordar el mes (aprobada el 29/02/2028 → 28/02/2029).
     */
    private function finalize(CustomerVersion $version): void
    {
        $approvedAt = now();
        $version->fill(['status' => CustomerVersionStatus::Approved, 'approved_at' => $approvedAt]);
        $customer = $version->customer;

        $customer->update([
            'current_version_id' => $version->id,
            'person_type' => $version->person_type,
            'document_type' => $version->document_type,
            'identification' => $version->identification,
            'name' => $version->name,
            'email' => $version->email,
            'phone' => $version->phone,
            'address' => $version->address,
            'municipality_id' => $version->municipality_id,
            'risk_level' => $version->risk_level,
            'is_pep' => $version->is_pep,
            'next_update_on' => $approvedAt->addMonthsNoOverflow(Customer::UPDATE_PERIOD_MONTHS)->toDateString(),
            'linked_on' => $customer->linked_on ?? $approvedAt->toDateString(),
            'status' => in_array($customer->status, [CustomerStatus::Pending, CustomerStatus::Rejected], true) ? CustomerStatus::Active : $customer->status,
        ]);
    }

    /**
     * Cambia el estado dentro de una transacción: bloquea la versión (debe estar en uno de los estados $from), aplica
     * el cambio y la guarda. Si $change lanza una excepción, todo se revierte.
     *
     * @param  list<CustomerVersionStatus>  $from
     * @param  callable(CustomerVersion): void  $change
     */
    private function transition(CustomerVersion $version, array $from, callable $change): CustomerVersion
    {
        return DB::transaction(function () use ($version, $from, $change): CustomerVersion {
            $locked = CustomerVersion::query()->with('customer')->lockForUpdate()->findOrFail($version->id);

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['version' => "El formato cambió de estado ({$locked->status->label()}): actualiza la página."]);
            }

            $change($locked);
            $locked->save();

            return $locked;
        });
    }
}
