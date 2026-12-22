<?php

use Illuminate\Support\Facades\Route;

// Enlace del cliente para diligenciar y firmar su formato sin usuario (fase 3, 2026-12-22): pública, fuera de 'auth'.
// El token secreto va en la URL; la identidad se confirma con un código enviado al correo del enlace.
Route::livewire('/sales/customers/form-update/{token}', 'sales::pages.customer-portal')
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware('throttle:30,1')
    ->name('customer-portal.show');

// Clientes (slug customers): el nombre de ruta inicia con el slug para que module.permission infiera el permiso.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('sales/customers')->name('customers.')->group(function (): void {
        Route::livewire('/', 'sales::pages.customer-index')->name('index');
        // Detalle con el formato y sus líneas: customers.show → permiso customers-read.
        Route::livewire('/{customer}', 'sales::pages.customer-show')->whereNumber('customer')->name('show');
    });
