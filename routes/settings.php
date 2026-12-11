<?php

use Illuminate\Support\Facades\Route;

// Mi cuenta exige, como el resto de la aplicación, usuario activo y sin clave temporal pendiente de cambio
// (2026-12-10): un usuario inactivo o con clave temporal no edita su perfil ni sus preferencias.
Route::middleware(['auth', 'ensure.active', 'force.password.change'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
    // Accesos directos de Inicio: pestaña propia de la configuración del usuario.
    Route::livewire('settings/shortcuts', 'pages::settings.shortcuts')->name('shortcuts.edit');
    // Preferencias de correo: cada usuario enciende o apaga los avisos por correo que le pueden llegar.
    Route::livewire('settings/notifications', 'pages::settings.notifications')->name('notifications.edit');
});

Route::middleware(['auth', 'ensure.active', 'force.password.change', 'verified'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
