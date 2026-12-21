{{--
    Página de bienvenida pública (ruta home, 2026-12-21). Presenta el sistema con el tema de la aplicación (app.css):
    empresa desde Datos de la empresa (nada escrito a mano), procesos reales y un solo llamado: Ingresar (o Ir al inicio
    si ya hay sesión). Es pública: no muestra cifras ni datos internos.
--}}
@php
    $company = app(\App\Settings\CompanySettings::class);
    $appName = config('app.name');
    $processes = [
        ['icon' => 'bi-cart3', 'tone' => 'primary', 'title' => 'Compras',
            'text' => 'Catálogo de productos y proveedores comerciales con su formato de vinculación, segmento y condiciones de pago.'],
        ['icon' => 'bi-capsule', 'tone' => 'success', 'title' => 'Farmacia',
            'text' => 'Pendientes de las sedes, envíos de Oficina Principal, productos nuevos, agotados y saldos del inventario.'],
        ['icon' => 'bi-briefcase', 'tone' => 'warning', 'title' => 'Administrativo',
            'text' => 'Requisiciones de aseo, papelería y cafetería, kardex, listas de precios, órdenes de compra y reevaluación de proveedores.'],
        ['icon' => 'bi-people', 'tone' => 'info', 'title' => 'Talento Humano',
            'text' => 'Empleados, hoja de vida, contratos, seguridad social, novedades y evaluaciones de desempeño.'],
        ['icon' => 'bi-building-check', 'tone' => 'danger', 'title' => 'Proveedores',
            'text' => 'Vinculación y actualización anual con verificación, listas restrictivas, visto bueno de cumplimiento y enlace seguro para el proveedor.'],
        ['icon' => 'bi-pen', 'tone' => 'secondary', 'title' => 'Firma electrónica',
            'text' => 'Firmas con contraseña en cada documento y código de verificación, conforme a la Ley 527 de 1999.'],
    ];
    $features = [
        ['icon' => 'bi-graph-up-arrow', 'title' => 'Indicadores por proceso', 'text' => 'Cifras, gráficos y listas de acción para decidir a tiempo.'],
        ['icon' => 'bi-shield-lock', 'title' => 'Acceso por roles', 'text' => 'Cada usuario ve solo lo que su rol permite, con auditoría de cambios.'],
        ['icon' => 'bi-file-earmark-spreadsheet', 'title' => 'Reportes y Excel', 'text' => 'Listados exportables y formatos en PDF listos para firmar.'],
        ['icon' => 'bi-question-circle', 'title' => 'Guía integrada', 'text' => 'Ayuda de cada pantalla con la tecla F1, paso a paso.'],
    ];
    $contact = array_filter([
        ['bi-geo-alt', trim(($company->address ?? '').($company->city ? ' · '.$company->city : ''), ' ·')],
        ['bi-telephone', $company->phone],
        ['bi-envelope', $company->email],
        ['bi-globe2', $company->website],
    ], fn (array $item): bool => filled($item[1]));
@endphp
<!doctype html>
<html lang="es" class="theme-fs-sm" data-bs-theme="light" data-bs-theme-color="default" dir="ltr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta name="description" content="{{ $appName }} · sistema de gestión de {{ $company->legal_name }}" />
    <title>{{ $appName }} · {{ $company->legal_name }}</title>
    <link rel="shortcut icon" href="{{ asset('images/logo.png') }}" />

    {{-- app.js trae la fuente de íconos (bootstrap-icons) que usan las tarjetas. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="welcome-body">
    <header class="welcome-header">
        <div class="container d-flex align-items-center justify-content-between gap-3">
            <a href="{{ route('home') }}" class="d-flex align-items-center gap-2 text-decoration-none">
                <img src="{{ $company->logoUrl() ?? asset('images/logo.png') }}" alt="Logo de {{ $company->legal_name }}" class="welcome-logo">
            </a>
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary" id="welcome-header-dashboard"><i class="bi bi-house-door" aria-hidden="true"></i> Ir al inicio</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-primary" id="welcome-header-login"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Ingresar</a>
            @endauth
        </div>
    </header>

    <main>
        <section class="welcome-hero">
            <div class="container">
                <div class="row align-items-center g-5">
                    <div class="col-lg-7">
                        <span class="welcome-eyebrow">Sistema de gestión empresarial</span>
                        <h1 class="welcome-title">{{ $appName }}</h1>
                        <p class="welcome-lead">
                            Compras, Farmacia, Administrativo y Talento Humano de <strong>{{ $company->legal_name }}</strong> en un solo lugar:
                            procesos con reglas claras, documentos firmados electrónicamente e indicadores para decidir.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            @auth
                                <a href="{{ route('dashboard') }}" class="btn btn-primary btn-lg" id="welcome-dashboard"><i class="bi bi-house-door" aria-hidden="true"></i> Ir al inicio</a>
                            @else
                                <a href="{{ route('login') }}" class="btn btn-primary btn-lg" id="welcome-login"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Ingresar</a>
                            @endauth
                            <a href="#welcome-processes" class="btn btn-outline-primary btn-lg">Conocer los procesos</a>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        {{-- Mosaico decorativo con los procesos (sin datos): refleja el tablero de la aplicación. --}}
                        <div class="welcome-mosaic" aria-hidden="true">
                            @foreach (array_slice($processes, 0, 4) as $process)
                                <div class="welcome-mosaic-tile">
                                    <span class="welcome-icon text-{{ $process['tone'] }} bg-{{ $process['tone'] }}-subtle"><i class="bi {{ $process['icon'] }}"></i></span>
                                    <span class="welcome-mosaic-label">{{ $process['title'] }}</span>
                                    <span class="welcome-mosaic-bar bg-{{ $process['tone'] }}"></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="welcome-section" id="welcome-processes" aria-labelledby="welcome-processes-title">
            <div class="container">
                <div class="text-center mb-4">
                    <h2 class="welcome-section-title" id="welcome-processes-title">Procesos</h2>
                    <p class="text-body-secondary mb-0">Cada área trabaja en su módulo; la información se comparte sin volver a digitarla.</p>
                </div>
                <div class="row g-4">
                    @foreach ($processes as $process)
                        <div class="col-md-6 col-xl-4">
                            <div class="card welcome-card h-100 mb-0">
                                <div class="card-body">
                                    <span class="welcome-icon text-{{ $process['tone'] }} bg-{{ $process['tone'] }}-subtle mb-3"><i class="bi {{ $process['icon'] }}" aria-hidden="true"></i></span>
                                    <h3 class="h5 mb-2">{{ $process['title'] }}</h3>
                                    <p class="text-body-secondary mb-0">{{ $process['text'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="welcome-section welcome-section-alt" aria-label="Características">
            <div class="container">
                <div class="row g-4">
                    @foreach ($features as $feature)
                        <div class="col-sm-6 col-lg-3">
                            <div class="d-flex gap-3">
                                <i class="bi {{ $feature['icon'] }} welcome-feature-icon" aria-hidden="true"></i>
                                <div>
                                    <h3 class="h6 mb-1">{{ $feature['title'] }}</h3>
                                    <p class="small text-body-secondary mb-0">{{ $feature['text'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    <footer class="welcome-footer">
        <div class="container d-flex flex-column flex-lg-row justify-content-between gap-3">
            <div>
                <div class="fw-semibold">{{ $company->legal_name }}</div>
                @if (filled($company->nit))
                    <div class="small text-body-secondary">NIT {{ $company->nit }}</div>
                @endif
            </div>
            @if ($contact !== [])
                <ul class="list-unstyled d-flex flex-column flex-md-row flex-wrap gap-2 gap-md-4 mb-0 small">
                    @foreach ($contact as [$icon, $value])
                        <li><i class="bi {{ $icon }} text-primary" aria-hidden="true"></i> {{ $value }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="container small text-body-secondary mt-3">© {{ now()->year }} {{ $company->legal_name }} · {{ $appName }}</div>
    </footer>
</body>

</html>
