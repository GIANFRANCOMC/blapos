@extends("System/layouts/main")

@section("content")
    <div id="app"
        @if($canOpenPublicAttendance)
            data-public-attendance-url="{{ route('tracking_attendances.public-access', ['branchId' => '__branch__'], false) }}"
        @endif
    ></div>
    @vite('resources/js/System/Pages/Customers/tracking_attendances/main.js')
@endsection
