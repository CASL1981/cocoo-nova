<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Punto único de escritura de la seguridad social y las novedades de un contrato (Talento Humano, fase 5).
 *
 * Reglas:
 * - RN-10: solo en un contrato activo (bloqueado con lockForUpdate: dos novedades al tiempo no se cruzan).
 * - La vigencia empieza en el ingreso o después y, si el contrato tiene terminación pactada, no la supera; el fin
 *   (opcional, vacío = vigente) no es anterior al inicio.
 * - Las vigencias de un contrato no se cruzan. Una novedad nueva NO cierra la anterior: se avisa y se pide corregirla
 *   (decisión del 2026-12-18; ContractNovelty::overlapMessage()).
 * - Copia el nombre del cargo (activo, o el ya guardado). Sin permiso de datos sensibles el salario no llega y se
 *   conserva el guardado.
 */
final class SaveContractNovelty
{
    /**
     * @param  array<string, mixed>  $data  atributos validados del formulario
     *
     * @throws ValidationException
     */
    public function execute(Contract $contract, array $data, ?ContractNovelty $novelty = null): ContractNovelty
    {
        return DB::transaction(function () use ($contract, $data, $novelty): ContractNovelty {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->id);

            if (! $contract->isActive()) {
                throw ValidationException::withMessages(['contract' => 'El contrato está terminado: sus novedades solo se consultan.']);
            }

            $novelty ??= new ContractNovelty(['contract_id' => $contract->id]);
            $keepPosition = $novelty->exists ? $novelty->getOriginal('position_id') : null;
            $novelty->fill($data);

            $name = HrCharacteristicOption::activePositionName((int) $novelty->position_id, $keepPosition);

            if ($name === null) {
                throw ValidationException::withMessages(['position_id' => 'Elige un cargo activo de Talento Humano → Cargos.']);
            }

            $novelty->position_name = $name;
            $this->ensureValidPeriod($contract, $novelty);
            $novelty->save();

            return $novelty;
        });
    }

    /**
     * Vigencia dentro del contrato y sin cruzarse con otra novedad (también la usa la Policy al restaurar).
     *
     * @throws ValidationException
     */
    public function ensureValidPeriod(Contract $contract, ContractNovelty $novelty): void
    {
        $startsOn = CarbonImmutable::parse($novelty->starts_on)->startOfDay();
        $endsOn = $novelty->ends_on === null ? null : CarbonImmutable::parse($novelty->ends_on)->startOfDay();

        if ($startsOn->lt($contract->hiring_date)) {
            throw ValidationException::withMessages(['starts_on' => 'La novedad no puede empezar antes del ingreso del contrato ('.$contract->hiring_date->format('d/m/Y').').']);
        }

        $limit = $contract->end_date;

        if ($limit !== null && ($startsOn->gt($limit) || ($endsOn !== null && $endsOn->gt($limit)))) {
            throw ValidationException::withMessages(['starts_on' => 'La novedad debe estar dentro del contrato: termina el '.$limit->format('d/m/Y').'.']);
        }

        if ($endsOn !== null && $endsOn->lt($startsOn)) {
            throw ValidationException::withMessages(['ends_on' => 'La fecha de fin no puede ser anterior a la de inicio.']);
        }

        $other = ContractNovelty::overlapping($contract->id, $startsOn, $endsOn, $novelty->exists ? $novelty->id : null);

        if ($other !== null) {
            throw ValidationException::withMessages(['starts_on' => ContractNovelty::overlapMessage($other)]);
        }
    }
}
