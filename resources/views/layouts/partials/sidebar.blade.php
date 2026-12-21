<!-- loader Start -->
    <div id="loading">
        <div class="loader simple-loader">
            <div class="loader-body">
                <img src="{{ asset('assets/images/loader.webp') }}" alt="loader" class="image-loader img-fluid" />
            </div>
        </div>
    </div>
<!-- loader END -->
<aside class="sidebar sidebar-base sidebar-white sidebar-default navs-rounded-all" id="first-tour"
    data-toggle="main-sidebar" data-sidebar="responsive">
    <div class="sidebar-header d-flex align-items-center justify-content-start">
        <a href="{{ route('dashboard') }}" class="navbar-brand" wire:navigate>
            <!--Logo start-->
            <div class="logo-main">
                <div class="logo-normal">
                    <img src="{{ asset('images/logo.png') }}" alt="logo" class="icon-30" height="32" width="32" />
                </div>
                <div class="logo-mini">
                    <img src="{{ asset('images/logo.png') }}" alt="logo" class="icon-30" height="32" width="32" />
                </div>
            </div>
            <!--logo End-->
            <h4 class="logo-title">COCOO</h4>
        </a>
        <div class="sidebar-toggle" data-toggle="sidebar" data-active="true">
            <i class="icon">
                <svg class="icon-10" width="10" height="10" viewBox="0 0 8 8" fill="none"
                    xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M7.29853 8C7.11974 8 6.94002 7.93083 6.80335 7.79248L3.53927 4.50446C3.40728 4.37085 3.33333 4.18987 3.33333 4.00036C3.33333 3.81179 3.40728 3.63081 3.53927 3.4972L6.80335 0.207279C7.07762 -0.069408 7.52132 -0.069408 7.79558 0.209174C8.06892 0.487756 8.06798 0.937847 7.79371 1.21453L5.02949 4.00036L7.79371 6.78618C8.06798 7.06286 8.06892 7.51201 7.79558 7.79059C7.65892 7.93083 7.47826 8 7.29853 8Z"
                        fill="white" />
                    <path
                        d="M3.96552 8C3.78673 8 3.60701 7.93083 3.47034 7.79248L0.206261 4.50446C0.0742745 4.37085 0.000325203 4.18987 0.000325203 4.00036C0.000325203 3.81179 0.0742745 3.63081 0.206261 3.4972L3.47034 0.207279C3.74461 -0.069408 4.18831 -0.069408 4.46258 0.209174C4.73591 0.487756 4.73497 0.937847 4.4607 1.21453L1.69649 4.00036L4.4607 6.78618C4.73497 7.06286 4.73591 7.51201 4.46258 7.79059C4.32591 7.93083 4.14525 8 3.96552 8Z"
                        fill="white" />
                </svg>
            </i>
        </div>
    </div>
    <div class="sidebar-body pt-0 data-scrollbar">
        <div class="sidebar-list">
            <!-- Sidebar Menu Start -->
            <ul class="navbar-nav iq-main-menu" id="sidebar-menu">
                <li class="nav-item static-item">
                    <a class="nav-link static-item disabled text-start" href="{{ route('dashboard') }}" tabindex="-1" wire:navigate>
                        <span class="default-icon">Home</span>
                        <span class="mini-icon" data-bs-toggle="tooltip" title="Home"
                            data-bs-placement="right">-</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a @class(['nav-link', 'active' => request()->routeIs('dashboard')]) href="{{ route('dashboard') }}" wire:navigate>
                        <i class="icon" data-bs-toggle="tooltip" title="Dashboard" data-bs-placement="right">
                            <svg width="20" class="icon-20" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4"
                                    d="M16.0756 2H19.4616C20.8639 2 22.0001 3.14585 22.0001 4.55996V7.97452C22.0001 9.38864 20.8639 10.5345 19.4616 10.5345H16.0756C14.6734 10.5345 13.5371 9.38864 13.5371 7.97452V4.55996C13.5371 3.14585 14.6734 2 16.0756 2Z"
                                    fill="currentColor"></path>
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M4.53852 2H7.92449C9.32676 2 10.463 3.14585 10.463 4.55996V7.97452C10.463 9.38864 9.32676 10.5345 7.92449 10.5345H4.53852C3.13626 10.5345 2 9.38864 2 7.97452V4.55996C2 3.14585 3.13626 2 4.53852 2ZM4.53852 13.4655H7.92449C9.32676 13.4655 10.463 14.6114 10.463 16.0255V19.44C10.463 20.8532 9.32676 22 7.92449 22H4.53852C3.13626 22 2 20.8532 2 19.44V16.0255C2 14.6114 3.13626 13.4655 4.53852 13.4655ZM19.4615 13.4655H16.0755C14.6732 13.4655 13.537 14.6114 13.537 16.0255V19.44C13.537 20.8532 14.6732 22 16.0755 22H19.4615C20.8637 22 22 20.8532 22 19.44V16.0255C22 14.6114 20.8637 13.4655 19.4615 13.4655Z"
                                    fill="currentColor"></path>
                            </svg>
                        </i>
                        <span class="item-name">Dashboard</span>
                    </a>
                </li>
                {{-- Indicadores por proceso (2026-12-14): reemplazan el enlace "Principal" de la plantilla.
                     Primer nivel "Indicadores" y un subnivel por proceso. No se marca "show" en el servidor:
                     resources/js/qompac/sidebar.js abre el submenú del enlace activo (marcarlo lo cerraba). --}}
                @canany(['view-administrative-indicators', 'view-purchasing-indicators', 'view-pharmacy-indicators', 'view-hr-indicators'])
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="collapse" href="#sidebar-indicators" role="button"
                            aria-expanded="false" aria-controls="sidebar-indicators" id="sidebar-indicators-toggle">
                            <i class="icon" data-bs-toggle="tooltip" title="Indicadores" data-bs-placement="right">
                                <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                            </i>
                            <span class="item-name">Indicadores</span>
                            <i class="right-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 5l7 7-7 7" />
                                </svg>
                            </i>
                        </a>
                        <ul class="sub-nav collapse" id="sidebar-indicators" data-parent="#sidebar-menu">
                        @can('view-administrative-indicators')
                            <li class="nav-item">
                                <a @class(['nav-link', 'active' => request()->routeIs('indicators.administrative')]) href="{{ route('indicators.administrative') }}" wire:navigate>
                                    <i class="icon">
                                        <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                            xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                        </svg>
                                    </i>
                                    <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Administrativo" data-bs-placement="right">A</i>
                                    <span class="item-name">Administrativo</span>
                                </a>
                            </li>
                        @endcan
                        @can('view-purchasing-indicators')
                            <li class="nav-item">
                                <a @class(['nav-link', 'active' => request()->routeIs('indicators.purchasing')]) href="{{ route('indicators.purchasing') }}" wire:navigate>
                                    <i class="icon">
                                        <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                            xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                        </svg>
                                    </i>
                                    <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Compras" data-bs-placement="right">C</i>
                                    <span class="item-name">Compras</span>
                                </a>
                            </li>
                        @endcan
                        @can('view-pharmacy-indicators')
                            <li class="nav-item">
                                <a @class(['nav-link', 'active' => request()->routeIs('indicators.pharmacy')]) href="{{ route('indicators.pharmacy') }}" wire:navigate>
                                    <i class="icon">
                                        <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                            xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                        </svg>
                                    </i>
                                    <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Farmacia" data-bs-placement="right">F</i>
                                    <span class="item-name">Farmacia</span>
                                </a>
                            </li>
                        @endcan
                        @can('view-hr-indicators')
                            <li class="nav-item">
                                <a @class(['nav-link', 'active' => request()->routeIs('indicators.human-resources')]) href="{{ route('indicators.human-resources') }}" wire:navigate>
                                    <i class="icon">
                                        <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                            xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                        </svg>
                                    </i>
                                    <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Talento Humano" data-bs-placement="right">T</i>
                                    <span class="item-name">Talento Humano</span>
                                </a>
                            </li>
                        @endcan
                        </ul>
                    </li>
                @endcanany
                {{-- <li class="nav-item">
                    <a class="nav-link" aria-current="page" href="./crypto-dashboard.html">
                        <i class="icon" data-bs-toggle="tooltip" title="Crypto" data-bs-placement="right">
                            <svg class="icon-20" width="20" height="20" viewBox="0 0 14 14" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4"
                                    d="M10.1167 0.333496H3.88856C1.61893 0.333496 0.333008 1.61942 0.333008 3.88905V10.1113C0.333008 12.3809 1.61893 13.6668 3.88856 13.6668H10.1167C12.3863 13.6668 13.6663 12.3809 13.6663 10.1113V3.88905C13.6663 1.61942 12.3863 0.333496 10.1167 0.333496Z"
                                    fill="currentColor" />
                                <path
                                    d="M3.91244 5.24609C3.61022 5.24609 3.36133 5.49498 3.36133 5.80313V10.3839C3.36133 10.6861 3.61022 10.935 3.91244 10.935C4.22059 10.935 4.46948 10.6861 4.46948 10.3839V5.80313C4.46948 5.49498 4.22059 5.24609 3.91244 5.24609Z"
                                    fill="currentColor" />
                                <path
                                    d="M7.02279 3.05957C6.72057 3.05957 6.47168 3.30846 6.47168 3.61661V10.384C6.47168 10.6862 6.72057 10.9351 7.02279 10.9351C7.33094 10.9351 7.57983 10.6862 7.57983 10.384V3.61661C7.57983 3.30846 7.33094 3.05957 7.02279 3.05957Z"
                                    fill="currentColor" />
                                <path
                                    d="M10.0932 7.66406C9.78502 7.66406 9.53613 7.91295 9.53613 8.2211V10.3841C9.53613 10.6863 9.78502 10.9352 10.0872 10.9352C10.3954 10.9352 10.6443 10.6863 10.6443 10.3841V8.2211C10.6443 7.91295 10.3954 7.66406 10.0932 7.66406Z"
                                    fill="currentColor" />
                            </svg>
                        </i>
                        <span class="item-name">Crypto</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="collapse" href="#horizontal-menu" role="button"
                        aria-expanded="false" aria-controls="horizontal-menu">
                        <i class="icon" data-bs-toggle="tooltip" title="Menu Style" data-bs-placement="right">
                            <svg width="20" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg" height="20" class="icon-20">
                                <path opacity="0.4"
                                    d="M22 11.9998C22 17.5238 17.523 21.9998 12 21.9998C6.477 21.9998 2 17.5238 2 11.9998C2 6.47776 6.477 1.99976 12 1.99976C17.523 1.99976 22 6.47776 22 11.9998Z"
                                    fill="currentColor"></path>
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M7.52075 10.8035C6.85975 10.8035 6.32275 11.3405 6.32275 11.9995C6.32275 12.6595 6.85975 13.1975 7.52075 13.1975C8.18175 13.1975 8.71875 12.6595 8.71875 11.9995C8.71875 11.3405 8.18175 10.8035 7.52075 10.8035ZM11.9999 10.8035C11.3389 10.8035 10.8019 11.3405 10.8019 11.9995C10.8019 12.6595 11.3389 13.1975 11.9999 13.1975C12.6609 13.1975 13.1979 12.6595 13.1979 11.9995C13.1979 11.3405 12.6609 10.8035 11.9999 10.8035ZM15.2813 11.9995C15.2813 11.3405 15.8183 10.8035 16.4793 10.8035C17.1403 10.8035 17.6773 11.3405 17.6773 11.9995C17.6773 12.6595 17.1403 13.1975 16.4793 13.1975C15.8183 13.1975 15.2813 12.6595 15.2813 11.9995Z"
                                    fill="currentColor"></path>
                            </svg>
                        </i>
                        <span class="item-name">Menu Style</span>
                        <i class="right-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" class="icon-18" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5l7 7-7 7" />
                            </svg>
                        </i>
                    </a>
                    <ul class="sub-nav collapse" id="horizontal-menu" data-bs-parent="#sidebar-menu">
                        <li class="nav-item">
                            <a class="nav-link" href="./index-horizontal.html">
                                <i class="icon">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <circle cx="12" cy="12" r="8" fill="currentColor"></circle>
                                        </g>
                                    </svg>
                                </i>
                                <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Horizontal"
                                    data-bs-placement="right">
                                    H
                                </i>
                                <span class="item-name"> Horizontal </span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="./index-dual-compact.html">
                                <i class="icon svg-icon">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <circle cx="12" cy="12" r="8" fill="currentColor"></circle>
                                        </g>
                                    </svg>
                                </i>
                                <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Dual Compact"
                                    data-bs-placement="right">
                                    D
                                </i>
                                <span class="item-name">Dual Compact</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="./index-boxed.html">
                                <i class="icon">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <circle cx="12" cy="12" r="8" fill="currentColor"></circle>
                                        </g>
                                    </svg>
                                </i>
                                <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Boxed Horizontal"
                                    data-bs-placement="right">
                                    B
                                </i>
                                <span class="item-name">Boxed Horizontal</span>
                            </a>
                        </li>
                    </ul>
                </li> --}}
                <li>
                    <hr class="hr-horizontal" />
                </li>
                <li class="nav-item static-item">
                    <a class="nav-link static-item disabled" href="#" tabindex="-1">
                        <span class="default-icon">Pages</span>
                        <span class="mini-icon">-</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="collapse" href="#sidebar-user" role="button"
                        aria-expanded="false" aria-controls="sidebar-user">
                        <i class="icon" data-bs-toggle="tooltip" title="Users" data-bs-placement="right">
                            <svg width="20" class="icon-20" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path
                                    d="M11.9488 14.54C8.49884 14.54 5.58789 15.1038 5.58789 17.2795C5.58789 19.4562 8.51765 20.0001 11.9488 20.0001C15.3988 20.0001 18.3098 19.4364 18.3098 17.2606C18.3098 15.084 15.38 14.54 11.9488 14.54Z"
                                    fill="currentColor"></path>
                                <path opacity="0.4"
                                    d="M11.949 12.467C14.2851 12.467 16.1583 10.5831 16.1583 8.23351C16.1583 5.88306 14.2851 4 11.949 4C9.61293 4 7.73975 5.88306 7.73975 8.23351C7.73975 10.5831 9.61293 12.467 11.949 12.467Z"
                                    fill="currentColor"></path>
                                <path opacity="0.4"
                                    d="M21.0881 9.21923C21.6925 6.84176 19.9205 4.70654 17.664 4.70654C17.4187 4.70654 17.1841 4.73356 16.9549 4.77949C16.9244 4.78669 16.8904 4.802 16.8725 4.82902C16.8519 4.86324 16.8671 4.90917 16.8895 4.93889C17.5673 5.89528 17.9568 7.0597 17.9568 8.30967C17.9568 9.50741 17.5996 10.6241 16.9728 11.5508C16.9083 11.6462 16.9656 11.775 17.0793 11.7948C17.2369 11.8227 17.3981 11.8371 17.5629 11.8416C19.2059 11.8849 20.6807 10.8213 21.0881 9.21923Z"
                                    fill="currentColor"></path>
                                <path
                                    d="M22.8094 14.817C22.5086 14.1722 21.7824 13.73 20.6783 13.513C20.1572 13.3851 18.747 13.205 17.4352 13.2293C17.4155 13.232 17.4048 13.2455 17.403 13.2545C17.4003 13.2671 17.4057 13.2887 17.4316 13.3022C18.0378 13.6039 20.3811 14.916 20.0865 17.6834C20.074 17.8032 20.1698 17.9068 20.2888 17.8888C20.8655 17.8059 22.3492 17.4853 22.8094 16.4866C23.0637 15.9589 23.0637 15.3456 22.8094 14.817Z"
                                    fill="currentColor"></path>
                                <path opacity="0.4"
                                    d="M7.04459 4.77973C6.81626 4.7329 6.58077 4.70679 6.33543 4.70679C4.07901 4.70679 2.30701 6.84201 2.9123 9.21947C3.31882 10.8216 4.79355 11.8851 6.43661 11.8419C6.60136 11.8374 6.76343 11.8221 6.92013 11.7951C7.03384 11.7753 7.09115 11.6465 7.02668 11.551C6.3999 10.6234 6.04263 9.50765 6.04263 8.30991C6.04263 7.05904 6.43303 5.89462 7.11085 4.93913C7.13234 4.90941 7.14845 4.86348 7.12696 4.82926C7.10906 4.80135 7.07593 4.78694 7.04459 4.77973Z"
                                    fill="currentColor"></path>
                                <path
                                    d="M3.32156 13.5127C2.21752 13.7297 1.49225 14.1719 1.19139 14.8167C0.936203 15.3453 0.936203 15.9586 1.19139 16.4872C1.65163 17.4851 3.13531 17.8066 3.71195 17.8885C3.83104 17.9065 3.92595 17.8038 3.91342 17.6832C3.61883 14.9167 5.9621 13.6046 6.56918 13.3029C6.59425 13.2885 6.59962 13.2677 6.59694 13.2542C6.59515 13.2452 6.5853 13.2317 6.5656 13.2299C5.25294 13.2047 3.84358 13.3848 3.32156 13.5127Z"
                                    fill="currentColor"></path>
                            </svg>
                        </i>
                        <span class="item-name">Usuarios</span>
                        <i class="right-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" class="icon-18" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5l7 7-7 7" />
                            </svg>
                        </i>
                    </a>
                    <ul class="sub-nav collapse" id="sidebar-user" data-bs-parent="#sidebar-menu">
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('profile.edit') }}" wire:navigate>
                                <i class="icon">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <circle cx="12" cy="12" r="8" fill="currentColor"></circle>
                                        </g>
                                    </svg>
                                </i>
                                <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="User Profile"
                                    data-bs-placement="right">
                                    P
                                </i>
                                <span class="item-name">Perfil</span>
                            </a>
                        </li>
                        @can('viewAny', \App\Models\Role::class)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('roles.index') }}" wire:navigate>
                                <i class="icon">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <circle cx="12" cy="12" r="8" fill="currentColor"></circle>
                                        </g>
                                    </svg>
                                </i>
                                <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="Roles y Permisos"
                                    data-bs-placement="right">
                                    R
                                </i>
                                <span class="item-name">Roles y Permisos</span>
                            </a>
                        </li>
                        @endcan
                        @can('viewAny', \App\Models\User::class)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('users.index') }}" wire:navigate>
                                <i class="icon">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <g>
                                            <circle cx="12" cy="12" r="8" fill="currentColor"></circle>
                                        </g>
                                    </svg>
                                </i>
                                <i class="sidenav-mini-icon" data-bs-toggle="tooltip" title="User List"
                                    data-bs-placement="right">
                                    U
                                </i>
                                <span class="item-name">Listado</span>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="collapse" href="#utilities-error" role="button"
                        aria-expanded="false" aria-controls="utilities-error">
                        <i class="icon" data-bs-toggle="tooltip" title="Utilities" data-bs-placement="right">
                            <svg width="20" class="icon-20" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4"
                                    d="M11.9912 18.6215L5.49945 21.864C5.00921 22.1302 4.39768 21.9525 4.12348 21.4643C4.0434 21.3108 4.00106 21.1402 4 20.9668V13.7087C4 14.4283 4.40573 14.8725 5.47299 15.37L11.9912 18.6215Z"
                                    fill="currentColor"></path>
                                <path fill-rule="evenodd" clip-rule="evenodd"
                                    d="M8.89526 2H15.0695C17.7773 2 19.9735 3.06605 20 5.79337V20.9668C19.9989 21.1374 19.9565 21.3051 19.8765 21.4554C19.7479 21.7007 19.5259 21.8827 19.2615 21.9598C18.997 22.0368 18.7128 22.0023 18.4741 21.8641L11.9912 18.6215L5.47299 15.3701C4.40573 14.8726 4 14.4284 4 13.7088V5.79337C4 3.06605 6.19625 2 8.89526 2ZM8.22492 9.62227H15.7486C16.1822 9.62227 16.5336 9.26828 16.5336 8.83162C16.5336 8.39495 16.1822 8.04096 15.7486 8.04096H8.22492C7.79137 8.04096 7.43991 8.39495 7.43991 8.83162C7.43991 9.26828 7.79137 9.62227 8.22492 9.62227Z"
                                    fill="currentColor"></path>
                            </svg>
                        </i>
                        <span class="item-name">Utilidades</span>
                        <i class="right-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" class="icon-18" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5l7 7-7 7" />
                            </svg>
                        </i>
                    </a>
                    <ul class="sub-nav collapse" id="utilities-error" data-bs-parent="#sidebar-menu">
                        @can('viewAny', \App\Models\ServicePoint::class)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('service-points.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Error 404"
                                    data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Centro de Costos</span>
                            </a>
                        </li>
                        @endcan
                        @can('viewAny', \App\Models\Characteristic::class)
                            <li class="nav-item">
                                <a class="nav-link" href="{{ route('characteristics.index') }}" wire:navigate>
                                    <i class="icon" data-bs-toggle="tooltip" title="Error 500"
                                    data-bs-placement="right">
                                        <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                            xmlns="http://www.w3.org/2000/svg">
                                            <g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                        </svg>
                                    </i>
                                <span class="item-name">Características</span>
                            </a>
                        </li>
                        @endcan
                        @can('viewAny', \App\Models\Process::class)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('processes.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Procesos" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Procesos</span>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                <li>
                    <hr class="hr-horizontal" />
                </li>
                <li class="nav-item static-item">
                    <a class="nav-link static-item disabled" href="#" tabindex="-1">
                        <span class="default-icon">Configuración</span>
                        <span class="mini-icon" data-bs-toggle="tooltip" title="Configuración"
                            data-bs-placement="right">-</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="collapse" href="#ui" role="button"
                        aria-expanded="false" aria-controls="utilities-error">
                        <i class="icon" data-bs-toggle="tooltip" title="Datos Generales" data-bs-placement="right">
                            <svg width="20" class="icon-20" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.4"
                                    d="M13.7505 9.70303V7.68318C13.354 7.68318 13.0251 7.36377 13.0251 6.97859V4.57356C13.0251 4.2532 12.764 4.00049 12.4352 4.00049H5.7911C3.70213 4.00049 2 5.653 2 7.68318V10.1155C2 10.3043 2.07737 10.4828 2.21277 10.6143C2.34816 10.7449 2.53191 10.8201 2.72534 10.8201C3.46035 10.8201 4.02128 11.3274 4.02128 11.9944C4.02128 12.6905 3.45068 13.2448 2.73501 13.2533C2.33849 13.2533 2 13.5257 2 13.9203V16.3262C2 18.3555 3.70213 19.9995 5.78143 19.9995H12.4352C12.764 19.9995 13.0251 19.745 13.0251 19.4265V17.3963C13.0251 17.0027 13.354 16.6917 13.7505 16.6917V14.8701C13.354 14.8701 13.0251 14.5497 13.0251 14.1655V10.4076C13.0251 10.0224 13.354 9.70303 13.7505 9.70303Z"
                                    fill="currentColor"></path>
                                <path
                                    d="M19.9787 11.9948C19.9787 12.69 20.559 13.2443 21.265 13.2537C21.6615 13.2537 22 13.5262 22 13.9113V16.3258C22 18.3559 20.3075 20 18.2186 20H15.0658C14.7466 20 14.4758 19.7454 14.4758 19.426V17.3967C14.4758 17.0022 14.1567 16.6921 13.7505 16.6921V14.8705C14.1567 14.8705 14.4758 14.5502 14.4758 14.1659V10.4081C14.4758 10.022 14.1567 9.70348 13.7505 9.70348V7.6827C14.1567 7.6827 14.4758 7.36328 14.4758 6.9781V4.57401C14.4758 4.25366 14.7466 4 15.0658 4H18.2186C20.3075 4 22 5.64406 22 7.6733V10.0407C22 10.2286 21.9226 10.4081 21.7872 10.5387C21.6518 10.6702 21.4681 10.7453 21.2747 10.7453C20.559 10.7453 19.9787 11.31 19.9787 11.9948Z"
                                    fill="currentColor"></path>
                            </svg>
                        </i>
                        <span class="item-name">Datos Generales</span>
                        <i class="right-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5l7 7-7 7" />
                            </svg>
                        </i>
                    </a>
                    <ul class="sub-nav collapse" id="ui" data-parent="#sidebar-menu">
                        @can('viewAny', \App\Models\ProcessSubstitution::class)
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('process-substitutions.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Reemplazo de director" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Reemplazo de director</span>
                            </a>
                        </li>
                        @endcan
                        @can('company-settings-read')
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('company-settings.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Datos de la empresa" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Datos de la empresa</span>
                            </a>
                        </li>
                        @endcan
                        @can('geographic-locations-read')
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('geographic-locations.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Ubicación geográfica" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Ubicación geográfica</span>
                            </a>
                        </li>
                        @endcan
                        @can('economic-activities-read')
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('economic-activities.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Actividades económicas (CIIU)" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Actividades económicas (CIIU)</span>
                            </a>
                        </li>
                        @endcan
                        @can('holidays-read')
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('holidays.index') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Festivos" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Festivos</span>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                {{-- Reglas de negocio (solo rol Administrador): resumen de solo consulta de la configuración. --}}
                @can('view-business-rules')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('business-rules.*') ? 'active' : '' }}" href="{{ route('business-rules.index') }}" wire:navigate>
                        <i class="icon" data-bs-toggle="tooltip" title="Reglas de negocio" data-bs-placement="right">
                            <i class="bi bi-sliders sidebar-bi-icon" aria-hidden="true"></i>
                        </i>
                        <span class="item-name">Reglas de negocio</span>
                    </a>
                </li>
                @endcan
                <li>
                    <hr class="hr-horizontal" />
                </li>
                {{-- Reportes y consultas personalizadas por módulo (mismas secciones que el menú Reportes del navbar);
                     las que aún no tienen reportes van deshabilitadas ("Próximamente"). --}}
                <li class="nav-item static-item">
                    <a class="nav-link static-item disabled" href="#" tabindex="-1">
                        <span class="default-icon">Reportes</span>
                        <span class="mini-icon" data-bs-toggle="tooltip" title="Reportes" data-bs-placement="right">-</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="collapse" href="#sidebar-reports" role="button"
                        aria-expanded="false" aria-controls="sidebar-reports" id="sidebar-reports-toggle">
                        <i class="icon" data-bs-toggle="tooltip" title="Reportes" data-bs-placement="right">
                            <i class="bi bi-bar-chart-line" aria-hidden="true"></i>
                        </i>
                        <span class="item-name">Reportes</span>
                        <i class="right-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5l7 7-7 7" />
                            </svg>
                        </i>
                    </a>
                    <ul class="sub-nav collapse" id="sidebar-reports" data-parent="#sidebar-menu">
                        <li class="nav-item">
                            <span class="nav-link disabled" aria-disabled="true">
                                <i class="icon" data-bs-toggle="tooltip" title="Compras · Próximamente" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Compras <small class="ms-1">· Próximamente</small></span>
                            </span>
                        </li>
                        <li class="nav-item">
                            <span class="nav-link disabled" aria-disabled="true">
                                <i class="icon" data-bs-toggle="tooltip" title="Farmacia · Próximamente" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Farmacia <small class="ms-1">· Próximamente</small></span>
                            </span>
                        </li>
                        @can('supply-periods-read')
                        <li class="nav-item">
                            <a class="nav-link" href="{{ route('supply-periods.delivery-report') }}" wire:navigate>
                                <i class="icon" data-bs-toggle="tooltip" title="Entregas de requisiciones por período" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Administrativo · Entregas de requisiciones</span>
                            </a>
                        </li>
                        @else
                        <li class="nav-item">
                            <span class="nav-link disabled" aria-disabled="true">
                                <i class="icon" data-bs-toggle="tooltip" title="Administrativo" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Administrativo</span>
                            </span>
                        </li>
                        @endcan
                        <li class="nav-item">
                            <span class="nav-link disabled" aria-disabled="true">
                                <i class="icon" data-bs-toggle="tooltip" title="Talento Humano · Próximamente" data-bs-placement="right">
                                    <svg class="icon-10" width="10" viewBox="0 0 24 24" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg"><g><circle cx="12" cy="12" r="8" fill="currentColor"></circle></g>
                                    </svg>
                                </i>
                                <span class="item-name">Talento Humano <small class="ms-1">· Próximamente</small></span>
                            </span>
                        </li>
                    </ul>
                </li>
            </ul>
            <!-- Sidebar Menu End -->
        </div>
    </div>
    <div class="sidebar-footer"></div>
</aside>
