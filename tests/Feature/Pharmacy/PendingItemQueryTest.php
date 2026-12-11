<?php

use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Pharmacy\App\Actions\AssignSentQuantity;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Models\InventoryBalance;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;

/** Ítem Cumplido de un pendiente terminado. */
function fulfilledItem(array $attributes = []): PendingItem
{
    return PendingItem::factory()->for(Pending::factory()->finished())->create([
        'generic_code' => 'G1', 'quantity' => 10, 'send_quantity' => 10, 'date_send' => now()->toDateString(),
        'number_day' => 2, 'status' => PendingItemStatus::Fulfilled, ...$attributes,
    ]);
}

it('muestra ítems de todas las sedes y estados con permiso de lectura de pendientes', function (): void {
    PendingItem::factory()->create(['generic_name' => 'ITEM ACTIVO']);
    fulfilledItem(['generic_name' => 'ITEM CUMPLIDO']);
    PendingItem::factory()->outOfStock()->create(['generic_name' => 'ITEM AGOTADO']);

    Livewire::actingAs(userWith('pendings-read'))
        ->test('pharmacy::pages.pending-item-query')
        ->assertSee('ITEM ACTIVO')
        ->assertSee('ITEM CUMPLIDO')
        ->assertSee('ITEM AGOTADO');
});

it('filtra por varios estados del ítem y por rango de fecha de la solicitud', function (): void {
    $old = Pending::factory()->finished()->create(['created_at' => now()->subMonth()]);
    PendingItem::factory()->for($old)->create(['generic_name' => 'SOLICITUD ANTIGUA', 'status' => PendingItemStatus::Pending]);
    fulfilledItem(['generic_name' => 'RECIENTE CUMPLIDO']);
    PendingItem::factory()->create(['generic_name' => 'RECIENTE SIN REVISION']);

    Livewire::actingAs(userWith('pendings-read'))
        ->test('pharmacy::pages.pending-item-query')
        ->set('filterStatuses', ['fulfilled', 'pending'])
        ->set('filterRequestFrom', now()->subWeek()->toDateString())
        ->assertSee('RECIENTE CUMPLIDO')
        ->assertDontSee('SOLICITUD ANTIGUA')
        ->assertDontSee('RECIENTE SIN REVISION');
});

it('corrige el enviado de un Cumplido a Parcial y devuelve la diferencia al saldo vigente', function (): void {
    $item = fulfilledItem();
    $balance = InventoryBalance::factory()->create([
        'product_id' => $item->product_id, 'generic_code' => 'G1', 'available_quantity' => 50, 'assigned_quantity' => 10,
        'created_at' => now()->subHour(),
    ]);
    // Los 10 enviados se descontaron de esta carga.
    $item->update(['load_assigned_quantity' => 10, 'load_assigned_at' => $balance->created_at]);

    Livewire::actingAs(userWith(['pendings-read', 'inventory-balances-reverse']))
        ->test('pharmacy::pages.pending-item-query')
        ->set('selected', [(string) $item->id])
        ->call('openCorrect')
        ->assertSet('correctTotal', '10')
        ->set('correctTotal', '6')
        ->call('saveCorrection')
        ->assertHasNoErrors()
        ->assertSet('showCorrect', false);

    $item->refresh();
    expect($item->status)->toBe(PendingItemStatus::Partial)
        ->and($item->send_quantity)->toBe(6)
        ->and($item->number_day)->toBeNull()
        ->and($balance->refresh()->assigned_quantity)->toBe(6);
});

it('al corregir a cero deja el ítem Pendiente sin fecha de envío', function (): void {
    $item = fulfilledItem();

    app(AssignSentQuantity::class)->correct($item, 0);

    $item->refresh();
    expect($item->status)->toBe(PendingItemStatus::Pending)
        ->and($item->send_quantity)->toBeNull()
        ->and($item->date_send)->toBeNull();
});

it('no devuelve saldo si la asignación es anterior a la carga vigente', function (): void {
    $item = fulfilledItem(['date_send' => now()->subDays(5)->toDateString()]);
    $balance = InventoryBalance::factory()->create([
        'product_id' => $item->product_id, 'generic_code' => 'G1', 'available_quantity' => 50, 'assigned_quantity' => 3,
    ]);

    app(AssignSentQuantity::class)->correct($item, 4);

    expect($balance->refresh()->assigned_quantity)->toBe(3);
});

it('al corregir solo devuelve lo que el ítem descontó de la carga vigente', function (): void {
    // 10 enviados antes de la carga vigente (ya los reflejó el ERP) y 2 después.
    $item = fulfilledItem(['quantity' => 20, 'send_quantity' => 10, 'status' => PendingItemStatus::Partial]);
    $balance = InventoryBalance::factory()->create(['product_id' => $item->product_id, 'generic_code' => 'G1', 'available_quantity' => 50, 'assigned_quantity' => 7]);
    $action = app(AssignSentQuantity::class);

    $action->assign($item, 2);
    expect($balance->refresh()->assigned_quantity)->toBe(9)
        ->and($item->refresh()->load_assigned_quantity)->toBe(2);

    $action->correct($item, 0);

    // Se devuelven 2, no 12: las 7 unidades asignadas por otros ítems siguen descontadas.
    expect($balance->refresh()->assigned_quantity)->toBe(7)
        ->and($item->refresh()->load_assigned_quantity)->toBe(0);
});

it('no corrige el enviado de un ítem con TB', function (): void {
    $item = fulfilledItem(['doc_number' => '123']);

    expect(fn () => app(AssignSentQuantity::class)->correct($item, 5))
        ->toThrow(ValidationException::class, 'quítelo antes de corregir');
    expect($item->refresh()->send_quantity)->toBe(10);
});

it('no muestra los ítems de pendientes eliminados, con o sin filtros', function (): void {
    $deleted = fulfilledItem(['generic_name' => 'ITEM DE PENDIENTE ELIMINADO']);
    $deleted->pending->delete();
    fulfilledItem(['generic_name' => 'ITEM VISIBLE']);

    Livewire::actingAs(userWith('pendings-read'))
        ->test('pharmacy::pages.pending-item-query')
        ->assertSee('ITEM VISIBLE')
        ->assertDontSee('ITEM DE PENDIENTE ELIMINADO');
});

it('exige inventory-balances-reverse para corregir', function (): void {
    $item = fulfilledItem();

    Livewire::actingAs(userWith('pendings-read'))
        ->test('pharmacy::pages.pending-item-query')
        ->set('selected', [(string) $item->id])
        ->call('openCorrect')
        ->assertForbidden();
});

it('niega la consulta sin permiso de lectura de pendientes', function (): void {
    $this->actingAs(userWith('inventory-balances-read'))
        ->get(route('pendings.items'))
        ->assertForbidden();
});
