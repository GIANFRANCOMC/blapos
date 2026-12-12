<!DOCTYPE html>

@php
    $ownerApp = config("app.owner_app");
    $companyRoute = ["company_slug" => $company->slug];
    $guestRoutes = [
        "home" => [
            "initParams" => route("guest.home.initParams", $companyRoute, false),
        ],
        "book_complaints" => [
            "initParams" => route("guest.book_complaints.initParams", $companyRoute, false),
            "store" => route("guest.book_complaints.store", $companyRoute, false),
            "status" => route("guest.book_complaints.status", $companyRoute + ["trackingCode" => "__tracking_code__"], false),
        ],
        "tracking_attendances" => [
            "initParams" => route("guest.tracking_attendances.initParams", $companyRoute, false),
            "qrCamera" => route("guest.tracking_attendances.qrCamera", $companyRoute, false),
        ],
    ];
@endphp

<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
    <head>
        @include('guest.layouts.partials.head')
        @vite(['resources/css/Guest/app.css', 'resources/js/Shared/disabled-controls.js'])
        <script>
            window.ownerApp = @json($ownerApp ?? null);
            window.company  = @json($company);
            window.guestRoutes = @json($guestRoutes);
            window.numericInputConfig = @json(\App\Helpers\System\Numbers::inputConfig());
            window.branch   = @json($branch ?? null);
            window.captchaSiteKey = @json(config("app.CAPTCHA_KEY_FRONTEND"));
            window.publicAttendanceAccess = @json($publicAttendanceAccess ?? null);
        </script>
    </head>
    <body class="fg-theme fg-guest-page">
        @include('guest.components.navigation-icon-sprite')
        @if($withMenu ?? true)
            <nav class="fg-guest-nav" aria-label="Navegación del portal">
                <div class="container">
                    <div class="navbar navbar-expand-lg fg-guest-nav__bar">
                        <button class="navbar-toggler fg-button fg-button--icon fg-guest-nav__toggle" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMenu" aria-controls="navbarMenu" aria-expanded="false" aria-label="Alternar menú">
                            <i class="fa-solid fa-bars" aria-hidden="true"></i>
                        </button>
                        <img src="{{ asset($company->logomark ? ('storage/'.$company->logomark) : $ownerApp->assets->img->logomark) }}" class="fg-guest-nav__logo" alt="{{ $company->commercial_name }}">
                        <div class="collapse navbar-collapse" id="navbarMenu">
                            <ul class="navbar-nav fg-guest-nav__links">
                                @foreach([
                                    ['route' => 'guest.home.index', 'icon' => 'catalog', 'label' => 'Catálogo público'],
                                    ['route' => 'guest.book_complaints.index', 'icon' => 'complaints', 'label' => 'Libro de reclamaciones'],
                                ] as $access)
                                    <li class="nav-item">
                                        <a class="nav-link fg-guest-access" href="{{ route($access['route'], $companyRoute, false) }}"
                                            @if(request()->routeIs($access['route'])) aria-current="page" @endif>
                                            <span class="fg-guest-access__icon">@include('guest.components.navigation-icon', ['icon' => $access['icon']])</span>
                                            <span>{{ $access['label'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            </nav>
        @endif
        @yield('content')

        @include("guest.layouts.partials.scripts")
        @vite('resources/js/Guest/Layout/main.js')
    </body>
</html>
