@php
    $fallbackCode = (int) ($statusCode ?? (isset($exception) && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $exception->getStatusCode() : ($code ?? 500)));
    if($fallbackCode < 500 || $fallbackCode > 599) $fallbackCode = 500;
@endphp
@include("errors.page", [
    "code" => $fallbackCode,
    "illustrationCode" => null,
    "heading" => "El servicio tuvo un problema",
    "description" => "No pudimos completar la solicitud en este momento.",
])
