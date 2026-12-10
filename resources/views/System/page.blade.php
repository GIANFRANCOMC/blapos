@extends('System.layouts.main')

@section('content')
    @php($mountTag = ($mountElement ?? 'div') === 'main' ? 'main' : 'div')

    <{{ $mountTag }} id="app"@foreach($mountData ?? [] as $name => $value) data-{{ $name }}="{{ $value }}"@endforeach></{{ $mountTag }}>

    @if(!empty($pageGlobals))
        <script>
            @foreach($pageGlobals as $name => $value)
                window[{{ \Illuminate\Support\Js::from($name) }}] = {{ \Illuminate\Support\Js::from($value) }};
            @endforeach
        </script>
    @endif

    @vite($entry)
@endsection
