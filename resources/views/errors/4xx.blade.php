@php
    $fallbackCode = (int) ($statusCode ?? (isset($exception) && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $exception->getStatusCode() : ($code ?? 400)));
    if($fallbackCode < 400 || $fallbackCode > 499) $fallbackCode = 400;
@endphp
@include("errors.page", [
    "code" => $fallbackCode,
    "illustrationCode" => null,
    "heading" => "La solicitud no está disponible",
    "description" => "Se produjo un problema al procesar esta solicitud.",
])
