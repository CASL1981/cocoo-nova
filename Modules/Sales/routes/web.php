<?php

use Illuminate\Support\Facades\Route;

// Clientes (slug customers): el nombre de ruta inicia con el slug para que module.permission infiera el permiso.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('sales/customers')->name('customers.')->group(function (): void {
        Route::livewire('/', 'sales::pages.customer-index')->name('index');
        // Detalle con el formato y sus líneas: customers.show → permiso customers-read.
        Route::livewire('/{customer}', 'sales::pages.customer-show')->whereNumber('customer')->name('show');
    });
