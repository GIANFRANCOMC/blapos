@php
    $ownerApp = config("app.owner_app");
    $logoPath = trim((string) data_get($ownerApp, "assets.img.logomark", ""));
    if($logoPath === "" || preg_match('/\A(?:[a-z][a-z0-9+.-]*:|\/\/)|[\\\\\x00-\x1F\x7F]/i', $logoPath)) {
        $logoPath = "System/assets/img/utils/owner_app/logomark.png";
    }

    $detail = is_string($publicErrorMessage ?? null) ? trim($publicErrorMessage) : "";
    if($detail === "" && ($errorMessageIsPublic ?? false) === true && is_string($msg ?? null)) {
        $detail = trim($msg);
    }

    $reference = is_string($errorReference ?? null) ? trim($errorReference) : "";
    if(!preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $reference)) $reference = "";
    $illustrationCode = isset($illustrationCode) && in_array((int) $illustrationCode, [400, 401, 403, 404, 405, 419, 422, 429, 500, 503], true)
        ? (int) $illustrationCode : null;

    $request = request();
    $errorRoute = $request->route();
    $publicGuestForm = $code === 419 && $errorRoute instanceof \Illuminate\Routing\Route
        && $errorRoute->getName() === "guest.book_complaints.store"
        && $errorRoute->getActionName() === \App\Http\Controllers\Guest\BookComplaintController::class."@store";
    if($publicGuestForm) {
        $heading = "El acceso temporal terminó";
        $description = "El acceso a este formulario terminó por seguridad. Revisa la información antes de enviarla de nuevo.";
    }

    $writeDescriptions = [
        405 => "La página no acepta esta solicitud. Revisa el estado de los cambios antes de repetirlos.",
        419 => "Vuelve a iniciar sesión y revisa el estado de los cambios antes de repetir la operación.",
        429 => "Espera unos minutos y revisa el estado de los cambios antes de repetir la operación.",
        500 => "No pudimos completar la solicitud. Revisa el estado del pago o cambio antes de repetirlo.",
        503 => "El servicio no está disponible. Revisa el estado de los cambios al volver antes de repetirlos.",
    ];
    if(!in_array($request->method(), ["GET", "HEAD"], true) && !$publicGuestForm && isset($writeDescriptions[$code])) {
        $description = $writeDescriptions[$code];
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="robots" content="noindex, nofollow"/>
    <title>Error {{ $code }}</title>
    <link rel="icon" href="{{ asset($logoPath) }}"/>
    @vite('resources/css/Shared/error-page.css')
</head>
<body class="fg-error-page">
    <div class="fg-theme fg-error-shell">
        <main class="fg-error-content" aria-labelledby="error-title">
            <div class="fg-error-copy">
                <span class="fg-error-code">Error {{ $code }}</span>
                <h1 id="error-title">{{ $heading }}</h1>
                <p class="fg-error-description">{{ $description }}</p>

                @if($detail !== "")
                    <p class="fg-error-detail">{{ $detail }}</p>
                @endif

                @if($reference !== "")
                    <p class="fg-error-reference"><code tabindex="0" data-error-reference>{{ $reference }}</code></p>
                @endif
            </div>
            <figure class="fg-error-art" aria-hidden="true">
                @if($illustrationCode !== null)
                    <img src="{{ asset('Shared/assets/errors/'.$illustrationCode.'.svg') }}" alt="" width="500" height="360" decoding="async"/>
                @else
                    <div class="fg-error-art__fallback">
                        <span class="fg-error-art__status">{{ $code }}</span>
                    </div>
                @endif
            </figure>
        </main>
    </div>
</body>
</html>
