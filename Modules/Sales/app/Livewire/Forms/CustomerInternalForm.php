<?php

declare(strict_types=1);

namespace Modules\Sales\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Sales\App\Enums\CustomerChannel;
use Modules\Sales\App\Enums\CustomerLinkedBy;
use Modules\Sales\App\Models\Customer;

/**
 * Espacio reservado de la empresa editado aparte del formato (botón "Editar espacio reservado" del detalle,
 * 2026-12-22): asociado, vinculado por y vendedor, listado de precio, canal y segmento. Se guarda en el cliente, no
 * en la versión firmada, así que se puede corregir con el formato en cualquier estado; el cambio de asociado tiene
 * sus propias reglas en UpdateCustomerInternal.
 */
final class CustomerInternalForm extends Form
{
    use SanitizesPayload;

    public ?Customer $customer = null;

    public bool $is_associate = false;

    public string $linked_by = 'company';

    public ?string $linker_name = null;

    public ?string $seller_id = null;

    public ?string $price_list = null;

    public ?string $channel = null;

    public ?string $commercial_segment = null;

    /** Carga los valores actuales del cliente. */
    public function setCustomer(Customer $customer): void
    {
        $this->customer = $customer;
        $this->is_associate = $customer->is_associate;
        $this->linked_by = $customer->linked_by->value;
        $this->linker_name = $customer->linker_name;
        $this->seller_id = $customer->seller_id === null ? null : (string) $customer->seller_id;
        $this->price_list = $customer->price_list;
        $this->channel = $customer->channel?->value;
        $this->commercial_segment = $customer->commercial_segment;
    }

    /** Vinculado por un vendedor: el vendedor (usuario) es obligatorio. */
    public function requiresSeller(): bool
    {
        return $this->linked_by === CustomerLinkedBy::Seller->value;
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        $customer = $this->customer;

        return [
            'is_associate' => ['boolean'],
            'linked_by' => ['required', Rule::enum(CustomerLinkedBy::class)],
            'linker_name' => ['nullable', 'string', 'max:150'],
            'seller_id' => [$this->requiresSeller() ? 'required' : 'nullable', Rule::in(array_keys(Customer::sellerOptions($customer?->seller_id)))],
            'price_list' => ['required', Rule::in(array_keys(Customer::priceListOptions($customer?->price_list)))],
            'channel' => ['required', Rule::enum(CustomerChannel::class)],
            'commercial_segment' => ['required', Rule::in(array_keys(Customer::segmentOptions($customer?->commercial_segment)))],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'is_associate' => 'asociado', 'linked_by' => 'vinculado por', 'linker_name' => 'funcionario que vincula',
            'seller_id' => 'vendedor', 'price_list' => 'listado de precio', 'channel' => 'canal', 'commercial_segment' => 'segmento comercial',
        ];
    }

    /**
     * Datos validados del espacio reservado (Customer::INTERNAL_FIELDS).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        $data['is_associate'] = (bool) $data['is_associate'];

        return $data;
    }
}
