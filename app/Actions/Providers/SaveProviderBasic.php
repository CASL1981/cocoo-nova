<?php

declare(strict_types=1);

namespace App\Actions\Providers;

use App\Enums\ProviderLinkageStatus;
use App\Enums\ProviderScope;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Punto único de escritura del proveedor básico (sin FO-300-01).
 *
 * Registrar: crea el tercero y su vinculación activa con el proceso, sin aprobación (compras
 * menores a 2 SMMLV). Editar: actualiza los datos básicos y las condiciones de pago del proceso;
 * la identificación no cambia si el proveedor ya está en uso o tiene formato aprobado.
 * Solo aplica a procesos que no exigen el formato a todos sus proveedores (Administrativo), y exige el criterio
 * de evaluación FO-400-37 de la vinculación.
 */
final class SaveProviderBasic
{
    /**
     * Registra (sin $linkage) o edita (con $linkage) un proveedor básico y su vinculación.
     *
     * Al registrar: crea el Provider y una ProviderLinkage Activa con approved_at = ahora (no pasa por
     * aprobación). Al editar: bloquea el proveedor, actualiza sus datos y las condiciones de la vinculación;
     * si la identificación está bloqueada (Provider::isIdentityLocked()) se conservan tipo de persona,
     * tipo de documento e identificación actuales aunque el formulario envíe otros.
     *
     * El criterio de evaluación se resuelve con EvaluationCriterion::ensureFor(): al editar, el criterio
     * ya guardado en la vinculación se admite aunque hoy esté inactivo.
     *
     * Lanza ValidationException si el proceso exige siempre el FO-300-01 (Comercial), si falta o no es
     * válido el criterio de evaluación, o si el proveedor ya tiene un FO-300-01 vigente (current_version_id).
     *
     * @param  array<string, mixed>  $data  Campos básicos del proveedor ya validados.
     * @param  array{payment_condition: ?string, payment_term: ?string, evaluation_criterion_id?: mixed}  $terms  Condiciones de la vinculación con el proceso.
     * @return ProviderLinkage La vinculación creada o actualizada.
     */
    public function execute(array $data, array $terms, ProviderScope $scope, ?ProviderLinkage $linkage = null): ProviderLinkage
    {
        if ($scope->requiresForm()) {
            throw ValidationException::withMessages(['name' => "Los proveedores {$scope->label()}s diligencian siempre el FO-300-01."]);
        }

        $terms['evaluation_criterion_id'] = EvaluationCriterion::ensureFor($scope, $terms['evaluation_criterion_id'] ?? null, $linkage?->evaluation_criterion_id);

        return DB::transaction(function () use ($data, $terms, $scope, $linkage): ProviderLinkage {
            if ($linkage === null) {
                $provider = Provider::create($data);

                return ProviderLinkage::create([
                    ...$terms,
                    'provider_id' => $provider->id,
                    'scope' => $scope,
                    'status' => ProviderLinkageStatus::Active,
                    'approved_at' => now(),
                ]);
            }

            $provider = Provider::query()->lockForUpdate()->findOrFail($linkage->provider_id);

            // Con formato aprobado los datos se actualizan por el FO-300-01, no por el registro básico.
            if ($provider->current_version_id !== null) {
                throw ValidationException::withMessages(['name' => 'El proveedor tiene FO-300-01: sus datos se actualizan con una nueva versión del formato.']);
            }

            // Identificación bloqueada: los valores guardados pisan los recibidos (array_merge da prioridad al segundo arreglo).
            if ($provider->isIdentityLocked()) {
                $data = array_merge($data, $provider->only(['person_type', 'document_type', 'identification']));
            }

            $provider->update($data);
            $linkage->update($terms);

            return $linkage;
        });
    }
}
