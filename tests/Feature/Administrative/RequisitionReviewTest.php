<?php

use App\Enums\Status;
use App\Livewire\NotificationBell;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use App\Models\Process;
use App\Models\ProcessSubstitution;
use App\Models\User;
use App\Notifications\SystemNotice;
use Database\Seeders\CharacteristicSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Administrative\App\Actions\RequisitionReview;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Models\ReviewExtension;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\RequisitionReviewRules;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

// Categorías y novedades de prórroga en Características; un período abierto con corte en 10 días.
beforeEach(function (): void {
    $this->seed(CharacteristicSeeder::class);

    foreach ([Article::CATEGORY_CHARACTERISTIC_CODE => ['Papelería'], ReviewExtension::REASON_CHARACTERISTIC_CODE => ['Incapacidad', 'Permiso']] as $code => $names) {
        $characteristic = Characteristic::where('code', $code)->firstOrFail();
        foreach ($names as $name) {
            CharacteristicOption::firstOrCreate(['characteristic_id' => $characteristic->id, 'name' => $name], ['status' => Status::Active]);
        }
    }

    $settings = app(AdministrativeSettings::class);
    $settings->fill(['review_business_days' => 2, 'manager_positions' => []])->save();

    $this->period = Period::factory()->create();
    $this->process = Process::factory()->create(['name' => 'Administrativo']);
    $this->director = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true]);
    $this->process->update(['director_id' => $this->director->id]);
    $this->employee = User::factory()->create(['process_id' => $this->process->id, 'can_request_supplies' => true]);
});

/** Requisición enviada por el empleado con dos líneas (5 y 3 unidades). */
function sentRequisition(User $employee, Period $period): Requisition
{
    $requisition = Requisition::factory()->create([
        'period_id' => $period->id, 'user_id' => $employee->id, 'process_id' => $employee->process_id, 'category' => 'Papelería',
    ]);

    foreach ([5, 3] as $quantity) {
        RequisitionItem::factory()->create([
            'requisition_id' => $requisition->id,
            'article_id' => Article::factory()->create(['category' => 'Papelería'])->id,
            'requested_quantity' => $quantity,
        ]);
    }

    return app(RequisitionWorkflow::class)->submit($requisition->fresh());
}

// ---- Quién revisa ----

it('al enviar fija el proceso revisor y el plazo del período', function (): void {
    $requisition = sentRequisition($this->employee, $this->period);

    expect($requisition->review_process_id)->toBe($this->process->id)
        ->and($requisition->review_deadline_on->toDateString())->toBe($this->period->review_deadline_on->toDateString())
        ->and(app(RequisitionReviewRules::class)->approverIds($requisition))->toBe([$this->director->id]);
});

it('al enviar desde la pantalla también fija el proceso revisor y avisa al director con su correo', function (): void {
    Notification::fake();
    $requisition = Requisition::factory()->create([
        'period_id' => $this->period->id, 'user_id' => $this->employee->id, 'process_id' => $this->process->id, 'category' => 'Papelería',
    ]);
    RequisitionItem::factory()->create([
        'requisition_id' => $requisition->id, 'article_id' => Article::factory()->create(['category' => 'Papelería'])->id, 'requested_quantity' => 2,
    ]);

    // La pantalla carga el empleado con pocas columnas: el envío no debe depender de esa relación.
    Livewire::actingAs($this->employee)->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->call('submit')->assertHasNoErrors();

    expect($requisition->fresh()->review_process_id)->toBe($this->process->id);
    Notification::assertSentTo($this->director, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Requisición por revisar');
});

it('la requisición del director la revisa Gerencia y la del director de Gerencia su reemplazo de solo requisiciones', function (): void {
    $management = Process::factory()->create(['name' => Process::GENERAL_MANAGEMENT]);
    $manager = User::factory()->create(['process_id' => $management->id, 'can_request_supplies' => true]);
    $management->update(['director_id' => $manager->id]);
    $financial = User::factory()->create();
    ProcessSubstitution::factory()->permanent()->onlyRequisitions()->create([
        'process_id' => $management->id, 'substitute_id' => $financial->id, 'starts_on' => now()->subYear()->toDateString(),
    ]);
    $rules = app(RequisitionReviewRules::class);

    $fromDirector = sentRequisition($this->director, $this->period);
    $fromManager = sentRequisition($manager, $this->period);

    expect($fromDirector->review_process_id)->toBe($management->id)
        ->and($rules->approverIds($fromDirector))->toEqualCanonicalizing([$manager->id, $financial->id])
        ->and($fromManager->review_process_id)->toBe($management->id)
        ->and($rules->approverIds($fromManager))->toBe([$financial->id]);

    // "Solo requisiciones" no da las demás facultades de Gerencia (ej. aprobar proveedores PEP).
    expect($management->isApprover($financial))->toBeFalse()
        ->and($management->isApprover($financial, forRequisitions: true))->toBeTrue();
});

// ---- Revisión del director ----

it('el director aprueba, ajusta o rechaza desde el detalle', function (): void {
    $approved = sentRequisition($this->employee, $this->period);
    $adjusted = sentRequisition($this->employee, $this->period);
    $rejected = sentRequisition($this->employee, $this->period);

    Livewire::actingAs($this->director)->test('administrative::pages.requisition-show', ['requisition' => $approved])
        ->call('approve')->assertHasNoErrors();

    $lines = $adjusted->items()->orderBy('id')->pluck('id');
    Livewire::actingAs($this->director)->test('administrative::pages.requisition-show', ['requisition' => $adjusted])
        ->call('openReview', 'adjust')
        ->set("reviewQuantities.{$lines[0]}", 2)
        ->set('reviewComment', 'Hay existencias en el área.')
        ->call('saveReview')->assertHasNoErrors();

    Livewire::actingAs($this->director)->test('administrative::pages.requisition-show', ['requisition' => $rejected])
        ->call('openReview', 'reject')
        ->call('saveReview')->assertHasErrors('reviewComment')
        ->set('reviewComment', 'No corresponde a tu área.')
        ->call('saveReview')->assertHasNoErrors();

    expect($approved->fresh()->status)->toBe(RequisitionStatus::Approved)
        ->and($approved->items()->pluck('approved_quantity')->all())->toEqualCanonicalizing([5, 3])
        ->and($approved->fresh()->reviewed_by)->toBe($this->director->id)
        ->and($adjusted->fresh()->status)->toBe(RequisitionStatus::Adjusted)
        ->and($adjusted->items()->orderBy('id')->pluck('approved_quantity')->all())->toBe([2, 3])
        ->and($adjusted->fresh()->review_comment)->toBe('Hay existencias en el área.')
        ->and($rejected->fresh()->status)->toBe(RequisitionStatus::Rejected)
        ->and($rejected->items()->pluck('approved_quantity')->unique()->all())->toBe([0]);
});

it('no deja revisar al solicitante, a otro usuario ni fuera de rango', function (): void {
    $requisition = sentRequisition($this->employee, $this->period);
    $line = $requisition->items()->orderBy('id')->firstOrFail();

    Livewire::actingAs($this->employee)->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->call('approve')->assertForbidden();
    Livewire::actingAs(User::factory()->create())->test('administrative::pages.requisition-show', ['requisition' => $requisition])
        ->assertForbidden();

    $review = app(RequisitionReview::class);
    $this->actingAs($this->director);

    expect(fn () => $review->adjust($requisition, [$line->id => 6], null))->toThrow(ValidationException::class)
        ->and(fn () => $review->adjust($requisition, $requisition->items()->pluck('id')->mapWithKeys(fn ($id) => [$id => 0])->all(), null))
        ->toThrow(ValidationException::class, 'usa Rechazar');

    // Sin cambios en las cantidades queda Aprobada, no Aprobada con ajustes.
    $review->adjust($requisition, $requisition->items()->pluck('requested_quantity', 'id')->all(), null);
    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Approved);
});

// ---- Plazo, prórrogas y aprobación por vencimiento ----

it('vencido el plazo el director no revisa; Administrativa da prórroga o aprueba tal como se pidió', function (): void {
    $first = sentRequisition($this->employee, $this->period);
    $second = sentRequisition($this->employee, $this->period);
    $admin = userWith(['supply-periods-read', 'supply-periods-process']);
    $review = app(RequisitionReview::class);

    $this->travelTo($this->period->review_deadline_on->addDay());

    expect($first->fresh()->reviewExpired())->toBeTrue();
    Livewire::actingAs($this->director)->test('administrative::pages.requisition-show', ['requisition' => $first])
        ->call('approve')->assertForbidden();

    // Prórroga para todas las enviadas del director en el período.
    $this->actingAs($admin);
    $covered = $review->extend($this->period, $this->process, null, 'Incapacidad', 'Incapacidad de tres días.', now()->toImmutable()->addDays(3));

    expect($covered)->toHaveCount(2)
        ->and($first->fresh()->awaitsReview())->toBeTrue()
        ->and(ReviewExtension::query()->count())->toBe(1)
        ->and($first->logs()->where('action', RequisitionLogAction::ExtensionGranted)->exists())->toBeTrue();

    // Vence también la prórroga: Administrativa aprueba con novedad y observación.
    $this->travel(4)->days();

    Livewire::actingAs($admin)->test('administrative::pages.requisition-admin-index')
        ->set('selected', [$second->id])
        ->call('openExpiryApproval')
        ->set('expiryReason', 'Permiso')
        ->call('approveOnExpiry')->assertHasErrors('expiryObservations')
        ->set('expiryObservations', 'El director no revisó en la prórroga.')
        ->call('approveOnExpiry')->assertHasNoErrors();

    expect($second->fresh()->status)->toBe(RequisitionStatus::Approved)
        ->and($second->fresh()->approved_on_expiry)->toBeTrue()
        ->and($second->fresh()->reviewed_by)->toBe($admin->id)
        ->and($second->items()->pluck('approved_quantity')->all())->toEqualCanonicalizing([5, 3]);
});

it('la prórroga exige novedad, observación y una fecha no pasada', function (): void {
    sentRequisition($this->employee, $this->period);
    $admin = userWith(['supply-periods-read', 'supply-periods-process']);
    $this->travelTo($this->period->review_deadline_on->addDay());

    Livewire::actingAs($admin)->test('administrative::pages.requisition-admin-index')
        ->call('openExtension')
        ->set('extProcessId', $this->process->id)
        ->set('extEndsOn', now()->subDay()->toDateString())
        ->call('grantExtension')->assertHasErrors(['extReason', 'extObservations'])
        ->set('extReason', 'Permiso')
        ->set('extObservations', 'Permiso por calamidad.')
        ->call('grantExtension')->assertHasErrors('extEndsOn')
        ->set('extEndsOn', now()->addDays(5)->toDateString())
        ->call('grantExtension')->assertHasNoErrors();

    expect(Requisition::query()->value('review_deadline_on')->toDateString())->toBe(now()->addDays(5)->toDateString());

    Livewire::actingAs(userWith('supply-periods-read'))->test('administrative::pages.requisition-admin-index')
        ->call('openExtension')->assertForbidden();
});

// ---- Avisos ----

it('avisa al director al enviar, al empleado al revisar y una sola vez el plazo vencido', function (): void {
    Notification::fake();
    $manager = userWith(['supply-periods-read', 'supply-periods-process']);

    $requisition = sentRequisition($this->employee, $this->period);
    Notification::assertSentTo($this->director, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Requisición por revisar' && $notice->mail === null);

    $this->travelTo($this->period->review_deadline_on->addDay());
    expect(app(RequisitionReview::class)->notifyExpired())->toBe(1)
        ->and(app(RequisitionReview::class)->notifyExpired())->toBe(0);
    Notification::assertSentTo($this->director, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Venció el plazo de revisión' && $notice->mail !== null);
    Notification::assertSentTo($manager, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Requisiciones con la revisión vencida');

    $this->actingAs($manager);
    app(RequisitionReview::class)->approveOnExpiry($requisition, 'Permiso', 'Sin revisión del director.');
    Notification::assertSentTo($this->employee, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Revisión de tu requisición' && $notice->mail !== null);
});

it('sin director, avisa a los gestores configurados por cargo', function (): void {
    Notification::fake();
    $this->process->update(['director_id' => null]);
    $position = HrCharacteristicOption::factory()->position()->create();
    $secretary = userWith(['supply-periods-process']);
    assignPosition($secretary, $position->id);
    $other = userWith(['supply-periods-process']);
    app(AdministrativeSettings::class)->fill(['manager_positions' => [$position->id]])->save();

    sentRequisition($this->employee, $this->period);

    Notification::assertSentTo($secretary, SystemNotice::class, fn (SystemNotice $notice) => $notice->title === 'Requisición sin aprobador');
    Notification::assertNotSentTo($other, SystemNotice::class);
});

// ---- Bandeja y campana ----

it('la bandeja muestra solo las requisiciones de los procesos que revisa el usuario', function (): void {
    $mine = sentRequisition($this->employee, $this->period);
    $otherProcess = Process::factory()->create();
    $foreign = sentRequisition(User::factory()->create(['process_id' => $otherProcess->id, 'can_request_supplies' => true]), $this->period);

    Livewire::actingAs($this->director)->test('administrative::pages.requisition-review-index')
        ->assertSee($mine->number())
        ->assertDontSee($foreign->number());

    Livewire::actingAs($this->employee)->test('administrative::pages.requisition-review-index')->assertForbidden();
});

it('la bandeja muestra primero las pendientes y luego de mayor a menor', function (): void {
    $older = sentRequisition($this->employee, $this->period);
    $reviewed = sentRequisition($this->employee, $this->period);
    $newer = sentRequisition($this->employee, $this->period);
    $this->actingAs($this->director);
    app(RequisitionReview::class)->approve($reviewed);

    Livewire::actingAs($this->director)->test('administrative::pages.requisition-review-index')
        ->set('filterStatus', '')
        ->assertSeeInOrder([$newer->number(), $older->number(), $reviewed->number()]);
});

it('la campana muestra los avisos y los marca como leídos al abrirlos', function (): void {
    $requisition = sentRequisition($this->employee, $this->period);
    $notification = $this->director->notifications()->firstOrFail();

    Livewire::actingAs($this->director)->test(NotificationBell::class)
        ->assertSee('Requisición por revisar')
        ->assertSet('unreadCount', 1)
        ->call('open', $notification->id)
        ->assertRedirect(route('requisition-reviews.show', $requisition));

    expect($notification->fresh()->read_at)->not->toBeNull();

    // Un usuario no abre avisos ajenos.
    Livewire::actingAs($this->employee)->test(NotificationBell::class)
        ->call('open', $notification->id)->assertNotFound();
});
