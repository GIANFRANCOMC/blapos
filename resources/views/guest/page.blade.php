@extends('guest.layouts.app')

@section('content')
    <x-vue-page :entry="$entry" :mount-data="$mountData ?? []" />
@endsection
