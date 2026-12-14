<?php

use Illuminate\Support\Facades\Route;

// Proveedores administrativos (línea administrative-providers): papelería, cafetería y otros.
// El tercero y su formato FO-300-01 son transversales (app/); aquí se gestiona la vinculación administrativa.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/providers')->name('administrative-providers.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.administrative-provider-index')->name('index');
        Route::livewire('/{linkage}', 'administrative::pages.administrative-provider-show')->name('show');
    });

// Evaluación de proveedores → Criterios de evaluación (línea provider-evaluation-criteria): catálogo del FO-400-37.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/provider-evaluation/criteria')->name('provider-evaluation-criteria.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.evaluation-criterion-index')->name('index');
    });

// Criterios de reevaluación (FO-400-38): misma línea de permisos; "reevaluation" no se mapea en module.permission y la
// página autoriza en mount() con ReevaluationCriterionPolicy::viewAny (provider-evaluation-criteria-read).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/provider-evaluation/reevaluation-criteria')->name('provider-evaluation-criteria.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.reevaluation-criterion-index')->name('reevaluation');
    });

// Reevaluaciones de proveedores de impacto alto (línea provider-reevaluations, FO-400-38).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/provider-evaluation/reevaluations')->name('provider-reevaluations.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.reevaluation-index')->name('index');
        Route::livewire('/{reevaluation}', 'administrative::pages.reevaluation-show')->name('show');
    });

// Artículos de aseo, papelería y cafetería (línea supply-articles) que piden los empleados.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/articles')->name('supply-articles.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.article-index')->name('index');
    });

// Kardex de los artículos de inventario propio (línea kardex): existencias y movimientos por artículo.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/kardex')->name('kardex.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.kardex-index')->name('index');
        Route::livewire('/{article}', 'administrative::pages.kardex-show')->name('show');
    });

// Listas de precios por proveedor (línea price-lists): encabezados y precios antes de IVA.
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/price-lists')->name('price-lists.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.price-list-index')->name('index');
    });

// Períodos y gestión de requisiciones (línea supply-periods). "requisitions" y "consolidation" no se mapean en
// module.permission: las páginas autorizan en mount() con RequisitionPolicy::viewAny (supply-periods-read).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/periods')->name('supply-periods.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.period-index')->name('index');
        Route::livewire('/requisitions', 'administrative::pages.requisition-admin-index')->name('requisitions');
        Route::livewire('/consolidation', 'administrative::pages.requisition-consolidation')->name('consolidation');
    });

// Reportes → Administrativo (línea supply-periods: el nombre inicia con el slug; "delivery-report" no se mapea en
// module.permission y la página autoriza en mount() con RequisitionPolicy::viewAny = supply-periods-read).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('reports/administrative')->name('supply-periods.')->group(function (): void {
        Route::livewire('/requisition-deliveries', 'administrative::pages.requisition-delivery-report')->name('delivery-report');
    });

// Reportes → Administrativo → Proveedores: información completa (2026-12-14). "report" no se mapea en module.permission:
// la página autoriza en mount() con ProviderLinkagePolicy::viewAny del proceso (administrative-providers-read).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('reports/administrative')->name('administrative-providers.')->group(function (): void {
        Route::livewire('/providers', 'administrative::pages.administrative-provider-report')->name('report');
    });

// Órdenes de compra (línea purchase-orders): listado con module.permission. El detalle va aparte, sin
// module.permission, porque también lo abre el director del proceso Administrativo para aprobar aunque no tenga
// permisos de la línea (PurchaseOrderPolicy::view).
Route::middleware(['auth', 'ensure.active', 'force.password.change', 'module.permission'])
    ->prefix('administrative/purchase-orders')->name('purchase-orders.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.purchase-order-index')->name('index');
    });

Route::middleware(['auth', 'ensure.active', 'force.password.change'])
    ->prefix('administrative/purchase-orders')->name('purchase-orders.')->group(function (): void {
        Route::livewire('/{purchaseOrder}', 'administrative::pages.purchase-order-show')->name('show');
    });

// Mis requisiciones: sin permiso de Spatie (RequisitionPolicy::createOwn = can_request_supplies). El detalle
// lo abren el dueño o Administrativa (RequisitionPolicy::view).
Route::middleware(['auth', 'ensure.active', 'force.password.change'])
    ->prefix('administrative/my-requisitions')->name('my-requisitions.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.my-requisition-index')->name('index');
        Route::livewire('/{requisition}', 'administrative::pages.requisition-show')->name('show');
    });

// Revisar requisiciones (director o reemplazo del proceso revisor): sin permiso de Spatie, lo valida
// RequisitionPolicy (reviewAny / view / review). El detalle es la misma página de la requisición.
Route::middleware(['auth', 'ensure.active', 'force.password.change'])
    ->prefix('administrative/reviews')->name('requisition-reviews.')->group(function (): void {
        Route::livewire('/', 'administrative::pages.requisition-review-index')->name('index');
        Route::livewire('/{requisition}', 'administrative::pages.requisition-show')->name('show');
    });
