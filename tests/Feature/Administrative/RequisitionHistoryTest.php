<?php

use App\Enums\Status;
use App\Enums\UserStatus;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\User;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\ImportRequisitionHistory;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionDeliverySituation;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;

// Historial de consumo del sistema anterior como requisiciones iniciales Cerradas (paso 11, decisiones del 2026-11-24).
beforeEach(function (): void {
    $this->seed(CharacteristicSeeder::class);
    CharacteristicOption::firstOrCreate(
        ['characteristic_id' => Characteristic::where('code', Article::CATEGORY_CHARACTERISTIC_CODE)->firstOrFail()->id, 'name' => 'Aseo'],
        ['status' => Status::Active],
    );
    $this->period = Period::factory()->create(['starts_on' => '2026-07-01', 'ends_on' => '2026-08-31', 'name' => 'JUL–AGO 2026',
        'opens_on' => '2026-06-01', 'cutoff_on' => '2026-06-20', 'review_deadline_on' => '2026-06-24']);
    $this->employee = User::factory()->create(['email' => 'farmacia17valencia@coodescor.org.co', 'role_id' => null,
        'can_request_supplies' => true, 'status' => UserStatus::Active]);
    $this->approver = User::factory()->create(['email' => 'areaserviciosfarmaceuticos@coodescor.org.co', 'role_id' => null]);
    $this->bags = Article::factory()->create(['name' => 'BOLSA DE BASURA BLANCA', 'category' => 'Aseo', 'legacy_ids' => [204]]);
    $this->soap = Article::factory()->create(['name' => 'JABON LIQUIDO', 'category' => 'Aseo', 'legacy_ids' => [12, 13]]);
});

/** Fila de la consulta del sistema anterior. */
function historyRow(array $attributes = []): array
{
    return [
        'legacy_order_id' => '1780', 'period_starts_on' => '2026-07-01', 'period_months' => '2', 'category' => 'Aseo',
        'requester_email' => 'farmacia17valencia@coodescor.org.co', 'requester_name' => 'MILEIDYS PEREZ OSORIO', 'requester_area' => 'farmacia',
        'approver_email' => 'areaserviciosfarmaceuticos@coodescor.org.co', 'legacy_status' => 'RECIBIDO', 'requested_at' => '2026-06-18 07:31:30',
        'approved_on' => '2026-06-18', 'received_on' => '2026-07-08', 'received_by' => 'MILEIDYS PEREZ OSORIO', 'rating' => '5', 'observations' => 'NULL',
        'article_legacy_id' => '204', 'article_name' => 'BOLSA DE BASURA BLANCA', 'article_unit' => 'UNIDAD', 'quantity' => '60',
        ...$attributes,
    ];
}

it('carga cada requisición anterior como inicial Cerrada con lo pedido aprobado y entregado', function (): void {
    $result = app(ImportRequisitionHistory::class)->execute([
        historyRow(),
        historyRow(['article_legacy_id' => '12', 'article_name' => 'JABON', 'quantity' => '2']),
        historyRow(['article_legacy_id' => '13', 'article_name' => 'JABON LIQUIDO', 'quantity' => '3']),
    ]);

    expect($result)->toMatchArray(['created' => 1, 'existing' => 0, 'warnings' => []]);

    $requisition = Requisition::query()->with(['items', 'logs'])->sole();
    expect($requisition->status)->toBe(RequisitionStatus::Closed)
        ->and($requisition->type)->toBe(RequisitionType::Ordinary)
        ->and($requisition->legacy_order_id)->toBe(1780)
        ->and($requisition->period_id)->toBe($this->period->id)
        ->and($requisition->user_id)->toBe($this->employee->id)
        ->and($requisition->reviewed_by)->toBe($this->approver->id)
        ->and($requisition->created_at->format('Y-m-d H:i'))->toBe('2026-06-18 07:31');

    // Los ids anteriores repetidos de un mismo artículo se suman en una línea.
    expect($requisition->items->pluck('approved_quantity', 'article_id')->all())->toEqual([$this->bags->id => 60, $this->soap->id => 5])
        ->and($requisition->items->firstWhere('article_id', $this->soap->id)->delivered_quantity)->toBe(5)
        ->and($requisition->logs->sole()->action)->toBe(RequisitionLogAction::Imported)
        ->and($requisition->logs->sole()->comment)->toContain('Requisición 1780 del sistema anterior, recibida.')
        ->toContain('Recibida el 08/07/2026 por MILEIDYS PEREZ OSORIO.');

    expect(RequisitionDeliverySituation::for($requisition->status, false))->toBe(RequisitionDeliverySituation::Closed);
});

it('no repite lo ya cargado e informa lo que no casa', function (): void {
    $import = app(ImportRequisitionHistory::class);
    $import->execute([historyRow()]);

    $result = $import->execute([
        historyRow(),
        historyRow(['legacy_order_id' => '1798', 'requester_email' => 'farmaciapueblonuevo@coodescor.org.co']),
        historyRow(['legacy_order_id' => '1799', 'article_legacy_id' => '140', 'article_name' => 'CORTE DE RESMAS']),
        historyRow(['legacy_order_id' => '1801', 'period_starts_on' => '2027-03-01']),
    ]);

    expect($result['created'])->toBe(0)
        ->and($result['existing'])->toBe(1)
        ->and(implode("\n", $result['warnings']))->toContain('farmaciapueblonuevo@coodescor.org.co: 1 requisición(es) omitida(s)')
        ->toContain('Artículo anterior 140 CORTE DE RESMAS')
        ->toContain('Requisición anterior 1801: no existe el período')
        ->and(Requisition::query()->count())->toBe(1);
});

it('deja como extraordinaria el segundo pedido del mismo empleado, período y categoría', function (): void {
    app(ImportRequisitionHistory::class)->execute([
        historyRow(['legacy_order_id' => '1800', 'requested_at' => '2026-06-19 10:00:00']),
        historyRow(['legacy_order_id' => '1798']),
    ]);

    expect(Requisition::query()->orderBy('legacy_order_id')->pluck('type', 'legacy_order_id')->all())
        ->toEqual([1798 => RequisitionType::Ordinary, 1800 => RequisitionType::Extraordinary]);
});

it('una requisición Cerrada solo se consulta y ocupa la ordinaria del período', function (): void {
    app(ImportRequisitionHistory::class)->execute([historyRow()]);
    $requisition = Requisition::query()->sole();

    $this->travelTo('2026-06-10');
    expect(fn () => app(RequisitionWorkflow::class)->create($this->employee, $this->period, 'Aseo'))
        ->toThrow(ValidationException::class, 'Ya tienes una requisición de Aseo en JUL–AGO 2026.');

    Livewire::actingAs($this->employee)->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->assertSee('Cerrada')
        ->assertSee('Cargada del sistema anterior')
        ->assertDontSee('Enviar');
});
