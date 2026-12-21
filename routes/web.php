<?php

use App\Http\Controllers\GuideImageController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Enlace del proveedor para actualizar y firmar el FO-300-01 sin usuario (2026-12-11): pública, fuera de 'auth'.
// El token secreto va en la URL; la identidad se confirma con un código enviado al correo del enlace.
Route::livewire('/providers/form-update/{token}', 'pages::provider-portal')
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('provider-portal.show');

// routes/web.php
Route::middleware(['auth', 'ensure.active'])->group(function () {
    // Fuera de 'force.password.change' a propósito: es la única pantalla
    // a la que un usuario con clave temporal SÍ puede llegar.
    Route::livewire('/password/force-change', 'pages::force-password-change')
        ->name('password.force-change');

    Route::middleware('force.password.change')->group(function () {

        Route::view('dashboard', 'dashboard')->name('dashboard');

        // Guía de usuario: abierta a todo usuario autenticado; cada tema filtra por sus permisos (GuideCatalog).
        Route::livewire('/guide', 'pages::guide')->name('guide.index');
        Route::get('/guide/images/{path}', GuideImageController::class)
            ->where('path', '[a-z0-9-]+/[a-z0-9-]+\.png')
            ->name('guide.image');

        // Verificar una firma electrónica por el código impreso en el PDF: abierta a todo usuario autenticado.
        Route::livewire('/signatures/verify', 'pages::signature-verify')->name('signatures.verify');

        // Reportes → Proveedores → Terceros PEP (2026-12-14): sin línea de permisos propia; la página autoriza en mount()
        // con ProviderLinkagePolicy::viewPepReport (datos sensibles de algún proceso u oficial de cumplimiento).
        Route::livewire('/reports/providers/pep', 'pages::provider-pep-report')->name('provider-reports.pep');

        // Indicadores por proceso (menú Home, 2026-12-14): cada pantalla autoriza con su Gate en mount().
        Route::prefix('indicators')->name('indicators.')->group(function () {
            Route::livewire('/administrative', 'pages::indicators.administrative')->name('administrative');
            Route::livewire('/purchasing', 'pages::indicators.purchasing')->name('purchasing');
            Route::livewire('/pharmacy', 'pages::indicators.pharmacy')->name('pharmacy');
            Route::livewire('/human-resources', 'pages::indicators.human-resources')->name('human-resources');
        });

        Route::middleware('module.permission')->prefix('users')->name('users.')->group(function () {
            Route::livewire('/', 'pages::user-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('roles')->name('roles.')->group(function () {
            Route::livewire('/', 'pages::role-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('service-points')->name('service-points.')->group(function () {
            Route::livewire('/', 'pages::service-point-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('characteristics')->name('characteristics.')->group(function () {
            Route::livewire('/', 'pages::characteristic-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('processes')->name('processes.')->group(function () {
            Route::livewire('/', 'pages::process-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('process-substitutions')->name('process-substitutions.')->group(function () {
            Route::livewire('/', 'pages::process-substitution-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('geographic-locations')->name('geographic-locations.')->group(function () {
            Route::livewire('/', 'pages::geographic-location-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('economic-activities')->name('economic-activities.')->group(function () {
            Route::livewire('/', 'pages::economic-activity-index')->name('index');
        });

        Route::middleware('module.permission')->prefix('holidays')->name('holidays.')->group(function () {
            Route::livewire('/', 'pages::holiday-index')->name('index');
        });

        // Resumen de reglas de negocio (solo consulta): sin module.permission, la página autoriza con el Gate
        // view-business-rules (solo rol Administrador).
        Route::livewire('/business-rules', 'pages::business-rules')->name('business-rules.index');

        Route::middleware('module.permission')->prefix('company-settings')->name('company-settings.')->group(function () {
            Route::livewire('/', 'pages::company-settings')->name('index');
        });
    });
});

require __DIR__.'/settings.php';
