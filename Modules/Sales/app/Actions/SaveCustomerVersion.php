<?php

declare(strict_types=1);

namespace Modules\Sales\App\Actions;

use App\Enums\PersonType;
use App\Models\EconomicActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\App\Enums\CustomerContactRole;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Enums\CustomerRequestType;
use Modules\Sales\App\Enums\CustomerStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\App\Livewire\Forms\CustomerForm;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Punto único de escritura de los datos del formato de clientes (FO-300-14 / FO-300-36) en Borrador.
 *
 * Crear: registra el cliente (Pendiente) con su espacio reservado y su primera versión (Vinculación). Editar: solo
 * versiones en Borrador. Calcula PEP y nivel de riesgo, limpia los campos que no aplican al tipo de persona y
 * reemplaza los contactos. La identificación y el tipo de persona solo cambian mientras el cliente nunca se ha aprobado.
 */
final class SaveCustomerVersion
{
    /**
     * Crea (sin $version) o edita (con $version en Borrador) el formato y devuelve la versión guardada.
     *
     * Nivel de riesgo (PersonType::riskLevel): PEP → Alto; no PEP → natural Medio, jurídica Bajo. Todo asociado es
     * PEP (nota del formato: "Los clientes asociados serán PEP"). Lanza ValidationException si la versión ya no
     * está en Borrador.
     *
     * @param  array<string, mixed>  $data  Campos de CustomerVersion::FORM_FIELDS ya validados.
     * @param  array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}>  $contacts  Por valor de CustomerContactRole.
     * @param  array<string, mixed>  $internal  Espacio reservado de la empresa (Customer::INTERNAL_FIELDS); vacío = no se toca (enlace del cliente, fase 3).
     */
    public function execute(array $data, array $contacts, array $internal, ?CustomerVersion $version = null): CustomerVersion
    {
        return DB::transaction(function () use ($data, $contacts, $internal, $version): CustomerVersion {
            $version = $version === null ? $this->createCustomer($data, $internal) : $this->lockDraft($version);
            $customer = $version->customer;

            // El espacio reservado se edita junto con el Borrador (antes de calcular PEP: ser asociado lo hace PEP).
            if ($internal !== [] && ! $customer->wasRecentlyCreated) {
                $customer->fill(self::internalFields($internal))->save();
            }

            // Un cliente con un formato aprobado conserva su identificación.
            $identityLocked = $customer->isIdentityLocked();
            if ($identityLocked) {
                $data = array_merge($data, $customer->only(['person_type', 'document_type', 'identification']));
            }

            $data = $this->clearNotApplicable($data);
            $personType = $data['person_type'] instanceof PersonType ? $data['person_type'] : PersonType::from($data['person_type']);
            // PEP y riesgo se calculan siempre en el servidor; todo asociado es PEP.
            $isPep = $customer->is_associate || self::evaluatePep($data);

            // La descripción de la actividad es siempre la del CIIU elegido.
            $data['economic_activity_description'] = filled($data['economic_activity_id'] ?? null)
                ? EconomicActivity::query()->whereKey($data['economic_activity_id'])->value('description')
                : null;

            $version->fill([...$data, 'is_pep' => $isPep, 'risk_level' => $personType->riskLevel($isPep)])->save();

            // Los accionistas solo existen en el formato jurídico: si la versión pasó a natural se borran.
            if ($personType === PersonType::Natural) {
                $version->shareholders()->delete();
            }

            $this->syncContacts($version, $contacts);

            // Mientras nunca se haya aprobado, los datos básicos del cliente salen del Borrador.
            if (! $identityLocked) {
                $customer->update([
                    ...$version->only(['person_type', 'document_type', 'identification', 'name', 'email', 'phone', 'address', 'municipality_id']),
                    'is_pep' => $version->is_pep,
                    'risk_level' => $version->risk_level,
                ]);
            }

            return $version;
        });
    }

    /**
     * Regla del formato: es PEP si administra recursos públicos, tiene relación con un PEP o se declara PEP, salvo
     * que su cargo haya terminado hace más de 2 años (Decreto 830 de 2021).
     *
     * 1. Administra recursos públicos o tiene relación con un PEP → PEP.
     * 2. No se declara PEP → no es PEP.
     * 3. Se declara PEP sin fecha de fin → PEP (cargo vigente).
     * 4. Con fecha de fin: PEP mientras fin + 2 años sea hoy o posterior (fin 10/05/2025 → PEP hasta el 10/05/2027).
     *
     * @param  array<string, mixed>  $data
     */
    public static function evaluatePep(array $data): bool
    {
        if (! empty($data['manages_public_resources']) || ! empty($data['has_pep_relationship'])) {
            return true;
        }

        if (empty($data['declares_pep'])) {
            return false;
        }

        $endsOn = $data['pep_ends_on'] ?? null;

        if ($endsOn === null || $endsOn === '') {
            return true;
        }

        return CarbonImmutable::parse($endsOn)->addYears(CustomerVersion::PEP_VALIDITY_YEARS)->gte(CarbonImmutable::today());
    }

    /**
     * Crea el cliente Pendiente con su espacio reservado y una versión nueva en memoria (número 1, Vinculación,
     * Borrador); execute() la guarda después.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $internal
     */
    private function createCustomer(array $data, array $internal): CustomerVersion
    {
        $customer = Customer::create([
            ...self::internalFields($internal),
            'person_type' => $data['person_type'],
            'document_type' => $data['document_type'],
            'identification' => $data['identification'],
            'name' => $data['name'],
            'status' => CustomerStatus::Pending,
        ]);

        $version = new CustomerVersion([
            'customer_id' => $customer->id,
            'number' => 1,
            'request_type' => CustomerRequestType::Linkage,
            'status' => CustomerVersionStatus::Draft,
        ]);

        return $version->setRelation('customer', $customer);
    }

    /** Bloquea la versión y confirma que siga en Borrador (otra persona pudo enviarla). */
    private function lockDraft(CustomerVersion $version): CustomerVersion
    {
        $locked = CustomerVersion::query()->with('customer')->lockForUpdate()->findOrFail($version->id);

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages(['name' => 'La versión ya no está en Borrador: no se puede editar.']);
        }

        return $locked;
    }

    /**
     * Limpia los campos del otro tipo de persona y los que no aplican según las respuestas:
     * - Otro tipo de persona: null (los booleanos, false).
     * - Sin recursos públicos ni PEP: cargo y fechas → null.
     * - Sin "Otro" en grupos de protección, sin ocupación "Otro" o "Independiente": su texto → null.
     * - Sin moneda extranjera o sin cuentas en el exterior: su detalle → null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clearNotApplicable(array $data): array
    {
        $personType = $data['person_type'] instanceof PersonType ? $data['person_type'] : PersonType::from($data['person_type']);
        $cleared = $personType === PersonType::Natural ? CustomerVersion::LEGAL_FIELDS : CustomerVersion::NATURAL_FIELDS;

        foreach ($cleared as $field) {
            $data[$field] = $field === 'accepts_credit_bureau' ? false : null;
        }

        if (empty($data['declares_pep']) && empty($data['manages_public_resources'])) {
            $data['public_office'] = $data['pep_starts_on'] = $data['pep_ends_on'] = null;
        }

        if (! in_array(CustomerForm::OTHER_OPTION, $data['protection_groups'] ?? [], true)) {
            $data['protection_group_other'] = null;
        }

        if (($data['occupation'] ?? null) !== CustomerForm::OTHER_OPTION) {
            $data['occupation_other'] = null;
        }

        if (($data['occupation'] ?? null) !== CustomerForm::INDEPENDENT_OPTION) {
            $data['independent_activity'] = null;
        }

        if (empty($data['foreign_currency_operations'])) {
            $data['foreign_currency_detail'] = null;
        }

        if (empty($data['has_foreign_accounts'])) {
            foreach (CustomerVersion::FOREIGN_ACCOUNT_FIELDS as $field) {
                $data[$field] = null;
            }
        }

        return $data;
    }

    /**
     * Reemplaza los contactos por fila fija del formato; una fila sin nombre, teléfono ni correo no se guarda.
     *
     * @param  array<string, array{name: ?string, job_title: ?string, phone: ?string, email: ?string}>  $contacts
     */
    private function syncContacts(CustomerVersion $version, array $contacts): void
    {
        $version->contacts()->delete();

        foreach (CustomerContactRole::cases() as $role) {
            $contact = array_filter($contacts[$role->value] ?? [], fn ($value) => $value !== null && $value !== '');

            if (array_diff_key($contact, ['job_title' => true]) !== []) {
                $version->contacts()->create(['role' => $role, ...$contact]);
            }
        }
    }

    /**
     * Espacio reservado listo para guardar: vinculado por vendedor copia el nombre del usuario elegido en linker_name;
     * vinculado por la empresa no lleva vendedor.
     *
     * @param  array<string, mixed>  $internal
     * @return array<string, mixed>
     */
    public static function internalFields(array $internal): array
    {
        $fields = array_intersect_key($internal, array_flip(Customer::INTERNAL_FIELDS));

        if (array_key_exists('linked_by', $fields)) {
            $linkedBy = $fields['linked_by'] instanceof CustomerLinkedBy ? $fields['linked_by'] : CustomerLinkedBy::tryFrom((string) $fields['linked_by']);
            $sellerId = $fields['seller_id'] ?? null;
            $seller = $linkedBy === CustomerLinkedBy::Seller && is_numeric($sellerId) ? User::query()->find((int) $sellerId) : null;
            $fields['seller_id'] = $seller?->id;

            if ($seller !== null) {
                $fields['linker_name'] = $seller->fullName();
            }
        }

        return $fields;
    }
}
