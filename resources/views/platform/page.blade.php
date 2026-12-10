@extends('platform.layouts.app')
@section('title', ($initialSection === 'httpErrors' ? 'Errores HTTP' : 'Clientes de la plataforma').' | Blapos')
@section('content')
    <x-vue-page
        entry="resources/js/Platform/app.js"
        mount-id="platform-app"
        :page-globals="['PlatformConfig' => $platformConfig]"
        script-stack="scripts"
    />
@endsection
