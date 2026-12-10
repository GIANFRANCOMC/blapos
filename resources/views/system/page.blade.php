@extends('system.layouts.app')

@section('content')
    <x-vue-page
        :entry="$entry"
        :mount-element="$mountElement ?? 'div'"
        :mount-data="$mountData ?? []"
        :page-globals="$pageGlobals ?? []"
    />
@endsection
