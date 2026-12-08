@extends("System/layouts/main")

@section("content")
    <div id="app"></div>
    <script>window.masterDataPaymentImageValidation = {{ \Illuminate\Support\Js::from($paymentImageValidation) }};</script>
    @vite('resources/js/System/Pages/General/master_data/main.js')
@endsection
