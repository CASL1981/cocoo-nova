<?php

use Illuminate\Support\Facades\Route;

// El nombre de ruta inicia con el slug de permisos (hr-characteristics) para que
// module.permission infiera el permiso requerido.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('human-resources/characteristics')->name('hr-characteristics.')->group(function (): void {
        Route::livewire('/', 'humanresources::pages.hr-characteristic-index')->name('index');
    });

// Empleados (slug employees): el nombre de ruta inicia con el slug para module.permission.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('human-resources/employees')->name('employees.')->group(function (): void {
        Route::livewire('/', 'humanresources::pages.employee-index')->name('index');
        // Hoja de vida (fase 2): employees.show → permiso employees-read.
        Route::livewire('/{employee}', 'humanresources::pages.employee-show')->whereNumber('employee')->name('show');
    });

// Niveles de evaluación (slug evaluation-levels): cómo se interpreta el resultado de las evaluaciones de desempeño.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('human-resources/evaluation-levels')->name('evaluation-levels.')->group(function (): void {
        Route::livewire('/', 'humanresources::pages.evaluation-level-index')->name('index');
    });

// Contratos de trabajo (slug employee-contracts, fase 4): el detalle se abre por uuid (RN-07: sin ids consecutivos).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('human-resources/contracts')->name('employee-contracts.')->group(function (): void {
        Route::livewire('/', 'humanresources::pages.contract-index')->name('index');
        Route::livewire('/{contract}', 'humanresources::pages.contract-show')->whereUuid('contract')->name('show');
    });
