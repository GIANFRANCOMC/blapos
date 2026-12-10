@props([
    'entry',
    'mountId' => 'app',
    'mountElement' => 'div',
    'mountData' => [],
    'pageGlobals' => [],
    'scriptStack' => null,
])

@php
    $mountTag = $mountElement === 'main' ? 'main' : 'div';
@endphp

<{{ $mountTag }} id="{{ $mountId }}"@foreach($mountData as $name => $value) data-{{ $name }}="{{ $value }}"@endforeach></{{ $mountTag }}>

@if($pageGlobals !== [])
    <script>
        @foreach($pageGlobals as $name => $value)
            window[{{ \Illuminate\Support\Js::from($name) }}] = {{ \Illuminate\Support\Js::from($value) }};
        @endforeach
    </script>
@endif

@if($scriptStack)
    @push($scriptStack)
        @vite($entry)
    @endpush
@else
    @vite($entry)
@endif
