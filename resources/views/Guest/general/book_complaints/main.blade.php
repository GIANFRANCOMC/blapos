@extends("Guest/layouts/main")

@section("content")
    <div id="app" data-form-limits="{{ json_encode($formLimits) }}"></div>
    @vite('resources/js/Guest/Pages/book_complaints/main.js')
@endsection
