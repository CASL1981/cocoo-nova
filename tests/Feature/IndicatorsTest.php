<?php

use App\Enums\ProviderScope;
use App\Models\Provider;
use App\Models\ProviderLinkage;
use App\Models\ProviderVersion;
use App\Support\Indicators\IndicatorPeriod;
use App\Support\Indicators\PharmacyIndicators;
use App\Support\Indicators\ProviderIndicators;
use App\Support\Indicators\RequisitionIndicators;
use Livewire\Livewire;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Requisition;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;

/*
 * Pantallas de indicadores por proceso (menú Home, 2026-12-14).
 */

it('abre cada pantalla de indicadores solo con un permiso de su proceso', function () {
    $this->actingAs(userWith('supply-periods-read'))->get(route('indicators.administrative'))->assertOk();
    $this->actingAs(userWith('supply-periods-read'))->get(route('indicators.purchasing'))->assertForbidden();
    $this->actingAs(userWith('supply-periods-read'))->get(route('indicators.pharmacy'))->assertForbidden();

    $this->actingAs(userWith('commercial-providers-read'))->get(route('indicators.purchasing'))->assertOk();
    $this->actingAs(userWith('stock-outs-read'))->get(route('indicators.pharmacy'))->assertOk();
    $this->actingAs(userWith())->get(route('indicators.administrative'))->assertForbidden();
});

it('muestra en Administrativo solo los bloques que el usuario puede consultar', function () {
    Livewire::actingAs(userWith('supply-periods-read'))->test('pages::indicators.administrative')
        ->assertSeeHtml('id="indicators-requisitions"')
        ->assertDontSeeHtml('id="indicators-administrative-providers"')
        ->assertDontSeeHtml('id="indicators-purchase-orders"')
        ->assertDontSeeHtml('id="indicators-kardex"');

    Livewire::actingAs(userWith(['administrative-providers-read', 'purchase-orders-read', 'kardex-read']))->test('pages::indicators.administrative')
        ->assertSeeHtml('id="indicators-administrative-providers"')
        ->assertSeeHtml('id="indicators-purchase-orders"')
        ->assertSeeHtml('id="indicators-kardex"')
        ->assertDontSeeHtml('id="indicators-requisitions"');
});

it('ya no muestra indicadores en Inicio', function () {
    $this->actingAs(actingAsAdmin())->get(route('dashboard'))->assertOk()->assertDontSee('dashboard-kpis-period');
});

it('cuenta los renovados del período y los compara con el anterior', function () {
    $renew = function (string $date): void {
        $provider = Provider::factory()->create();
        ProviderLinkage::factory()->scope(ProviderScope::Commercial)->active()->for($provider)->create();
        ProviderVersion::factory()->approved()->for($provider)->create(['approved_at' => $date]);
    };
    $renew('2026-03-10');
    $renew('2026-03-20');
    $renew('2026-02-05');

    $march = (new ProviderIndicators(ProviderScope::Commercial, new IndicatorPeriod(2026, 3)))->summary();

    expect($march['renewed'])->toBe(2)
        ->and($march['renewed_previous'])->toBe(1)
        ->and($march['renewed_change'])->toBe(100)
        ->and($march['active'])->toBe(3);
});

it('lista los formatos que vencen en 60 días con su vinculación', function () {
    $provider = Provider::factory()->create();
    $linkage = ProviderLinkage::factory()->scope(ProviderScope::Administrative)->active()->for($provider)->create();
    ProviderVersion::factory()->approved()->for($provider)->create();
    $provider->update(['next_update_on' => now()->addDays(20)->toDateString()]);

    $indicators = new ProviderIndicators(ProviderScope::Administrative, new IndicatorPeriod((int) now()->year, 0));

    expect($indicators->expiringList())->toHaveCount(1)
        ->and($indicators->expiringList()[0]['linkage_id'])->toBe($linkage->id)
        ->and($indicators->summary()['to_renew_short'])->toBe(1)
        ->and((new ProviderIndicators(ProviderScope::Commercial, new IndicatorPeriod((int) now()->year, 0)))->expiringList())->toBe([]);
});

it('calcula el cumplimiento de requisiciones sin contar las rechazadas', function () {
    Requisition::factory()->count(2)->create(['status' => RequisitionStatus::Received, 'submitted_at' => '2026-05-10']);
    Requisition::factory()->create(['status' => RequisitionStatus::Closed, 'submitted_at' => '2026-05-11']);
    Requisition::factory()->create(['status' => RequisitionStatus::Approved, 'submitted_at' => '2026-05-12']);
    Requisition::factory()->create(['status' => RequisitionStatus::Rejected, 'submitted_at' => '2026-05-13']);
    Requisition::factory()->create(['status' => RequisitionStatus::Received, 'submitted_at' => '2026-04-10']);

    $summary = (new RequisitionIndicators(new IndicatorPeriod(2026, 5)))->summary();

    expect($summary['made'])->toBe(5)
        ->and($summary['fulfilled'])->toBe(3)
        ->and($summary['fulfillment'])->toBe(75)
        ->and($summary['fulfilled_change'])->toBe(200);
});

it('cuenta los ítems por enviar de pendientes terminados y su sede', function () {
    $pending = Pending::factory()->finished()->create();
    PendingItem::factory()->for($pending)->create(['status' => PendingItemStatus::Partial, 'quantity' => 10, 'send_quantity' => 4]);
    PendingItem::factory()->for($pending)->create(['status' => PendingItemStatus::Fulfilled, 'quantity' => 5, 'send_quantity' => 5]);
    PendingItem::factory()->for(Pending::factory()->create())->create(['status' => PendingItemStatus::Unreviewed]);

    $indicators = new PharmacyIndicators(new IndicatorPeriod((int) now()->year, 0), actingAsAdmin());

    expect($indicators->summary()['items_to_send'])->toBe(1)
        ->and($indicators->summary()['units_to_send'])->toBe(6)
        ->and(array_sum($indicators->toSendByServicePoint()['values']))->toBe(1)
        ->and($indicators->oldestToSendList()[0]['pending_id'])->toBe($pending->id);
});

it('compara con el mes anterior o con el año anterior', function () {
    expect((new IndicatorPeriod(2026, 1))->previous())->toEqual(new IndicatorPeriod(2025, 12))
        ->and((new IndicatorPeriod(2026, 0))->previous())->toEqual(new IndicatorPeriod(2025, 0))
        ->and(IndicatorPeriod::change(5, 0))->toBeNull()
        ->and(IndicatorPeriod::change(3, 4))->toBe(-25);
});
