@extends('Platform.layouts.app')
@section('title', ($initialSection === 'httpErrors' ? 'Errores HTTP' : 'Clientes').' | Blapos')
@section('content')
<div id="platform-app"></div>
<script>
    window.PlatformConfig = {{ Illuminate\Support\Js::from([
        'user' => ['name' => $platformUser->name, 'email' => $platformUser->email],
        'brandLogo' => asset('System/assets/img/utils/owner_app/logomark.png'),
        'initialTenantId' => $initialTenantId,
        'initialSection' => $initialSection,
        'initialErrorContext' => $initialErrorContext,
        'validation' => \App\Http\Requests\Platform\PlatformFormFields::forShell(),
        'routes' => [
            'tenants' => route('platform.tenants.index'),
            'tenantApi' => route('platform.api.tenants.index'),
            'httpErrors' => route('platform.httpErrors.index'),
            'legacyHttpErrors' => route('legacy.platform.httpErrors.index'),
            'httpErrorApi' => route('platform.api.httpErrors.index'),
            'httpErrorTenantApi' => route('platform.api.tenants.httpErrors.index', ['tenant' => '__tenant__']),
            'httpErrorTenantOptions' => route('platform.api.httpErrors.tenantOptions'),
            'profile' => route('platform.api.profile.update'),
            'logout' => route('platform.logout'),
            'login' => route('platform.login'),
        ],
    ]) }};
</script>
@endsection
@push('scripts')
@vite('resources/js/Platform/app.js')
@endpush
