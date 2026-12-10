<!DOCTYPE html>

<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
    <head>
        @include("system.layouts.partials.head")
        @vite(['resources/css/System/fg/auth.css', 'resources/js/Shared/disabled-controls.js'])
    </head>
    <body class="fg-theme">
        {{ $slot }}
        @include('shared.sweetalert')
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" defer></script>
    </body>
</html>
