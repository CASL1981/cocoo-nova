<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Forms;

use App\Enums\UserStatus;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\User;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Administrative\App\Enums\KardexMovementType;

/**
 * Formulario de un movimiento manual del kardex (entrada, salida, ajuste o saldo inicial).
 * Las reglas de saldo y fecha frente al último movimiento las aplica RegisterKardexMovement.
 */
final class KardexMovementForm extends Form
{
    use SanitizesPayload;

    public string $type = '';

    public string $moved_on = '';

    public int|string|null $quantity = null;

    // Solo en ajustes: increase (suma) o decrease (resta).
    public string $direction = 'increase';

    public ?int $received_by = null;

    public ?string $observations = null;

    public function start(KardexMovementType $type): void
    {
        $this->reset();
        $this->type = $type->value;
        $this->moved_on = now()->toDateString();
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        $type = KardexMovementType::tryFrom($this->type);

        return [
            'type' => ['required', Rule::in(array_map(fn (KardexMovementType $case) => $case->value,
                [...KardexMovementType::manual(), KardexMovementType::Opening]))],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'quantity' => ['required', 'integer', $type === KardexMovementType::Opening ? 'min:0' : 'min:1', 'max:10000000'],
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'received_by' => [$type === KardexMovementType::Exit ? 'required' : 'nullable', 'integer',
                Rule::exists(User::class, 'id')->where('status', UserStatus::Active->value)->whereNull('deleted_at')],
            'observations' => [$type === KardexMovementType::Adjustment ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'moved_on.before_or_equal' => 'La fecha no puede ser futura.',
            'received_by.required' => 'Indica quién recibe la salida.',
            'observations.required' => 'Explica el motivo del ajuste.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['moved_on' => 'fecha', 'quantity' => 'cantidad', 'received_by' => 'quien recibe', 'observations' => 'observación'];
    }

    /**
     * Datos validados: la cantidad ya con signo en los ajustes.
     *
     * @return array{type: KardexMovementType, moved_on: string, quantity: int, received_by: ?int, observations: ?string}
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        $type = KardexMovementType::from($data['type']);
        $quantity = (int) $data['quantity'];

        return [
            'type' => $type,
            'moved_on' => (string) $data['moved_on'],
            'quantity' => $type === KardexMovementType::Adjustment && $data['direction'] === 'decrease' ? -$quantity : $quantity,
            'received_by' => isset($data['received_by']) ? (int) $data['received_by'] : null,
            'observations' => $data['observations'] ?? null,
        ];
    }
}
