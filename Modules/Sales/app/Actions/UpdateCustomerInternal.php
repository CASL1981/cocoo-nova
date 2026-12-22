<?php

declare(strict_types=1);

namespace Modules\Sales\App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerVersion;

/**
 * Punto único para corregir el espacio reservado de la empresa sin editar el formato (botón "Editar espacio
 * reservado", 2026-12-22). Lo usa solo el personal interno: el cliente no lo ve ni lo cambia desde su enlace.
 *
 * Listado de precio, canal, segmento y vendedor se guardan en el cliente y no forman parte del contenido firmado
 * (CustomerVersion::signatureContent): se cambian con el formato en cualquier estado.
 *
 * "Es asociado" es un cambio de proceso: todo asociado es PEP (riesgo alto) y lo aprueba el Consejo de
 * Administración. Por eso:
 * - con un formato en revisión (verificación, cumplimiento o aprobación) no se cambia: quien firmó lo hizo con la ruta
 *   de aprobación calculada al enviar; hay que devolverlo a Borrador;
 * - con un Borrador, se recalculan su PEP y riesgo (la ruta se fija al enviarlo);
 * - el resumen del cliente (PEP y riesgo) se recalcula con el formato vigente o, si no tiene, el Borrador.
 */
final class UpdateCustomerInternal
{
    /**
     * @param  array<string, mixed>  $internal  Datos validados de CustomerInternalForm.
     *
     * @throws ValidationException (clave "is_associate") si se cambia el asociado con un formato en revisión
     */
    public function execute(Customer $customer, array $internal): Customer
    {
        return DB::transaction(function () use ($customer, $internal): Customer {
            $customer = Customer::query()->with(['openVersion', 'currentVersion'])->lockForUpdate()->findOrFail($customer->id);
            $associate = (bool) ($internal['is_associate'] ?? $customer->is_associate);
            $associateChanged = $associate !== $customer->is_associate;
            $open = $customer->openVersion;

            if ($associateChanged && $open !== null && $open->status->isUnderReview()) {
                throw ValidationException::withMessages(['is_associate' => 'El formato está en revisión: para cambiar si es asociado, devuélvelo primero a Borrador (cambia quién lo aprueba).']);
            }

            $customer->fill(SaveCustomerVersion::internalFields($internal));

            if ($associateChanged) {
                if ($open !== null && $open->isDraft()) {
                    $this->refreshPep($open, $associate);
                }

                $summary = $customer->currentVersion ?? $open;
                $isPep = $associate || ($summary !== null && SaveCustomerVersion::evaluatePep($summary->only(['manages_public_resources', 'has_pep_relationship', 'declares_pep', 'pep_ends_on'])));
                $customer->is_pep = $isPep;
                $customer->risk_level = $customer->person_type->riskLevel($isPep);
            }

            $customer->save();

            return $customer;
        });
    }

    /** PEP y riesgo del Borrador con el nuevo valor de asociado (todo asociado es PEP). */
    private function refreshPep(CustomerVersion $version, bool $associate): void
    {
        $isPep = $associate || SaveCustomerVersion::evaluatePep($version->only(['manages_public_resources', 'has_pep_relationship', 'declares_pep', 'pep_ends_on']));
        $version->update(['is_pep' => $isPep, 'risk_level' => $version->person_type->riskLevel($isPep)]);
    }
}
