{{--
    Diseño de las páginas públicas para terceros (enlace del proveedor, 2026-12-11, y del cliente, 2026-12-22):
    sin menú, barra superior ni datos de la aplicación; solo el nombre y el logo de la empresa (Datos de la empresa).
    Carga los mismos estilos y scripts de la aplicación (formularios, modales, toasts y confirmaciones). Variables del
    #[Layout]: $title y $subtitle (por defecto, los del proveedor).
--}}
@php $company = app(\App\Settings\CompanySettings::class); @endphp
<!doctype html>
<html lang="es" class="theme-fs-sm" data-bs-theme="light" data-bs-theme-color="default" dir="ltr">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta name="robots" content="noindex, nofollow" />
    <title>{{ $title ?? 'Actualización del FO-300-01' }} · {{ $company->legal_name }}</title>
    <link rel="shortcut icon" href="{{ asset('images/logo.png') }}" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @livewireStyles
</head>

<body class="portal-body">
    <header class="portal-header">
        <div class="container d-flex align-items-center gap-3">
            <img src="{{ $company->logoUrl() ?? asset('images/logo.png') }}" alt="" class="portal-logo" height="40">
            <div>
                <div class="portal-company">{{ $company->legal_name }}</div>
                <div class="portal-subtitle">{{ $subtitle ?? 'Vinculación y actualización de proveedores' }}</div>
            </div>
        </div>
    </header>

    <main class="container portal-main">
        {{ $slot }}
    </main>

    @livewireScriptConfig

    <x-toast-container />
</body>

</html>
