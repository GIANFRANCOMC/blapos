@extends('platform.layouts.app')
@section('title', 'Acceso administrativo')
@section('content')
<div class="platform-login">
    <div class="platform-card platform-login__card">
        <div class="platform-card__body p-4">
            <div class="mb-4"><div class="platform-brand mb-2"><img class="platform-brand__logo" src="{{ asset('System/assets/img/utils/owner_app/logomark.png') }}" alt="Blapos"><span>Blapos</span></div><h1 class="platform-title">Administración SaaS</h1><p class="platform-subtitle">Gestiona clientes, módulos y comunicaciones.</p></div>
            <form id="platform-login-form" method="POST" action="{{ route('platform.login.store') }}" data-validation="{{ json_encode($validation, JSON_THROW_ON_ERROR) }}">@csrf
                @foreach(['email' => ['Correo', 'email', 'username'], 'password' => ['Contraseña', 'password', 'current-password']] as $name => [$label, $type, $autocomplete])
                    @php($field = $validation['fields'][$name])
                    <div class="fg-field mb-3" data-validation-field="{{ $name }}">
                        <label class="fg-field__label" for="platform-login-{{ $name }}">{{ $label }}@if($field['required'])<span class="fg-required" aria-hidden="true">*</span>@endif</label>
                        <input class="form-control @error($name) is-invalid @enderror" id="platform-login-{{ $name }}" type="{{ $type }}" name="{{ $name }}" autocomplete="{{ $autocomplete }}" aria-describedby="platform-login-{{ $name }}-error" @error($name) aria-invalid="true" @enderror @required($field['required']) @if($name === 'email') value="{{ old('email') }}" autofocus @endif>
                        <small id="platform-login-{{ $name }}-error" class="fg-field__message fg-error" role="alert" @if(!$errors->has($name)) hidden @endif>{{ $errors->first($name) }}</small>
                    </div>
                @endforeach
                <button class="btn platform-btn-primary text-white w-100">Ingresar</button>
            </form>
        </div>
    </div>
</div>
@endsection
@push('scripts')
    @vite('resources/js/Platform/app.js')
@endpush
