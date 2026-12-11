<?php

use App\Enums\MailAudience;
use App\Enums\MailNotification;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Support\MailPreferences;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// Preferencias de correo por usuario (Mi cuenta → Notificaciones, decisiones del 2026-12-09).

it('tiene un catálogo completo: cada perfil resuelve con una habilidad registrada', function (): void {
    foreach (MailAudience::cases() as $audience) {
        expect(Gate::has($audience->ability()))->toBeTrue("Falta la habilidad {$audience->ability()}")
            ->and($audience->label())->not->toBeEmpty();
    }

    foreach (MailNotification::cases() as $notification) {
        expect($notification->label())->not->toBeEmpty()->and($notification->description())->not->toBeEmpty();
    }

    expect(collect(MailNotification::cases())->filter->isMandatory()->all())->toBe([
        1 => MailNotification::RequisitionDelivered,
        3 => MailNotification::RequisitionReviewExpired,
        4 => MailNotification::RequisitionWithoutApprover,
        6 => MailNotification::RequisitionsReviewExpiredSummary,
    ]);
});

it('envía el correo salvo que el usuario lo apague; la campana llega siempre', function (): void {
    $user = User::factory()->create(['can_request_supplies' => true]);
    $notice = new SystemNotice('Revisión de tu requisición', 'Aprobada', null, 'bi-check', MailNotification::RequisitionReviewResult);

    expect($notice->via($user))->toBe(['database', 'mail']);

    MailPreferences::set($user, MailNotification::RequisitionReviewResult->value, false);
    expect($user->refresh()->mail_opt_outs)->toBe(['requisition_review_result'])
        ->and($notice->via($user))->toBe(['database']);

    // Volver a encenderlo aplica desde ese momento.
    MailPreferences::set($user, MailNotification::RequisitionReviewResult->value, true);
    expect($user->refresh()->mail_opt_outs)->toBeNull()
        ->and($notice->via($user))->toBe(['database', 'mail'])
        ->and((new SystemNotice('Aviso', 'Solo campana'))->via($user))->toBe(['database']);
});

it('no permite apagar los obligatorios ni los avisos de otros perfiles', function (): void {
    $user = User::factory()->create(['can_request_supplies' => true]);

    expect(fn () => MailPreferences::set($user, MailNotification::RequisitionDelivered->value, false))
        ->toThrow(ValidationException::class, 'obligatorio')
        ->and(fn () => MailPreferences::set($user, MailNotification::RequisitionReceiptIssue->value, false))
        ->toThrow(ValidationException::class, 'no está disponible')
        ->and(fn () => MailPreferences::set($user, 'inexistente', false))
        ->toThrow(ValidationException::class);

    // Un obligatorio se envía aunque la clave haya quedado guardada (aviso que pasó a ser obligatorio).
    $user->forceFill(['mail_opt_outs' => [MailNotification::RequisitionDelivered->value]])->save();
    expect(MailPreferences::wants($user, MailNotification::RequisitionDelivered))->toBeTrue();
});

it('muestra solo los avisos de los perfiles del usuario', function (): void {
    $requester = User::factory()->create(['can_request_supplies' => true]);
    $manager = userWith(['supply-periods-read', 'supply-periods-process']);
    $manager->forceFill(['can_request_supplies' => false])->save();
    $nobody = User::factory()->create(['can_request_supplies' => false]);

    expect(array_keys(MailPreferences::visibleTo($requester)))->toBe(['requisition_requester'])
        ->and(array_keys(MailPreferences::visibleTo($manager)))->toBe(['requisition_manager'])
        ->and(MailPreferences::visibleTo($nobody))->toBe([]);

    Livewire::actingAs($nobody)->test('pages::settings.notifications')
        ->assertSeeHtml('id="mail-notifications-empty"');
});

it('guarda cada interruptor al instante y restaura todos', function (): void {
    $user = User::factory()->create(['can_request_supplies' => true]);

    Livewire::actingAs($user)->test('pages::settings.notifications')
        ->assertSee('Requisiciones · como solicitante')
        ->assertSee('Obligatorio')
        ->assertSet('enabled.requisition_review_result', true)
        ->set('enabled.requisition_review_result', false)
        ->assertDispatched('toast');

    expect($user->refresh()->mail_opt_outs)->toBe(['requisition_review_result']);

    Livewire::actingAs($user)->test('pages::settings.notifications')
        ->assertSet('enabled.requisition_review_result', false)
        ->call('enableAll')
        ->assertSet('enabled.requisition_review_result', true);

    expect($user->refresh()->mail_opt_outs)->toBeNull();

    $this->actingAs($user)->get(route('notifications.edit'))->assertOk();
});
