<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\{ErrorReference};
use App\Http\Middleware\{VerifyCsrfToken};
use Illuminate\Auth\{AuthenticationException};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Contracts\Debug\{ExceptionHandler};
use Illuminate\Contracts\Encryption\{Encrypter};
use Illuminate\Http\{Request};
use Illuminate\Routing\Exceptions\{InvalidSignatureException};
use Illuminate\Session\{TokenMismatchException};
use Illuminate\Support\Facades\{Route};
use Symfony\Component\HttpKernel\Exception\{HttpException, MethodNotAllowedHttpException, NotFoundHttpException};
use Tests\{TestCase};

final class ErrorPagesTest extends TestCase {

    public function test_common_error_pages_share_the_same_layout(): void {

        foreach([400, 401, 403, 404, 405, 419, 422, 429, 500, 503] as $code) {

            $html = view("errors.{$code}")->render();

            $this->assertStringContainsString("Error {$code}", $html);
            $this->assertStringContainsString("<title>Error {$code}</title>", $html);
            $this->assertStringContainsString('<html lang="es">', $html);
            $this->assertStringContainsString("class=\"fg-error-page\"", $html);
            $this->assertDoesNotMatchRegularExpression('/<(?:a|form|header|footer)\b/', $html);
            $this->assertStringNotContainsString("fg-error-tip", $html);
            $this->assertStringNotContainsString("Centro de ayuda", $html);
            $this->assertStringNotContainsString("¿Necesitas ayuda?", $html);
            $this->assertStringNotContainsString('href="#error-help"', $html);
            $this->assertStringNotContainsString("Contactar soporte", $html);
            $this->assertStringNotContainsString("mailto:", $html);
            $this->assertStringNotContainsString("tel:", $html);
            $reference = $this->app->make("request")->attributes->get(ErrorReference::ATTRIBUTE)->id;
            $this->assertStringContainsString($reference, $html);
            $this->assertSame(0, substr_count($html, "<button"));
            $this->assertMatchesRegularExpression('/<p class="fg-error-reference"><code[^>]+data-error-reference>'.preg_quote($reference, '/').'<\/code><\/p>/', $html);
            $this->assertStringNotContainsString("data-error-copy", $html);
            $this->assertStringNotContainsString("error-page.js", $html);

        }

    }

    public function test_error_page_has_no_navigation_or_request_data(): void {

        $original = $this->app->make("request");
        $request = Request::create("http://localhost/private-report?token=secret-link-token", "POST", [
            "email" => "private-person@example.test", "note" => "PRIVATE_FORM_CONTENT",
        ]);

        try {

            $this->app->instance("request", $request);
            $html = view("errors.500", ["actionHref" => "https://navigation-sentinel.invalid/private", "actionText" => "Ir al inicio"])->render();
            $this->assertDoesNotMatchRegularExpression('/<(?:a|form)\b/', $html);
            $reference = $request->attributes->get(ErrorReference::ATTRIBUTE)->id;
            $this->assertStringContainsString($reference, $html);
            foreach(["secret-link-token", "private-person@example.test", "PRIVATE_FORM_CONTENT", "/private-report", "navigation-sentinel.invalid", "Ir al inicio"] as $privateValue) {

                $this->assertStringNotContainsString($privateValue, $html);

            }

        }finally {

            $this->app->instance("request", $original);

        }

    }

    public function test_uncertain_writes_keep_the_recovery_warning_in_one_description(): void {

        $original = $this->app->make("request");
        $request = Request::create("http://localhost/operation", "POST");

        try {

            $this->app->instance("request", $request);
            foreach([405, 419, 429, 500, 503] as $code) {

                $html = view("errors.{$code}")->render();
                $this->assertSame(1, preg_match('/class="fg-error-description">([^<]+)<\/p>/', $html, $description));
                $this->assertStringContainsString("estado", $description[1]);
                $this->assertStringContainsString("antes de repetir", $description[1]);
                $this->assertLessThanOrEqual(110, mb_strlen($description[1]));
                $this->assertStringNotContainsString("fg-error-tip", $html);

            }

        }finally {

            $this->app->instance("request", $original);

        }

    }

    public function test_public_error_details_are_escaped(): void {

        $html = view("errors.404", ["publicErrorMessage" => " <script>alert(1)</script> "])->render();

        $this->assertStringContainsString('<p class="fg-error-detail">&lt;script&gt;alert(1)&lt;/script&gt;</p>', $html);
        $this->assertStringNotContainsString("<script>alert(1)</script>", $html);

    }

    public function test_unlisted_http_errors_keep_their_actual_code_without_an_unrelated_illustration(): void {

        config()->set("app.debug", false);
        $original = $this->app->make("request");

        try {

            foreach([402, 418, 451, 499, 599] as $code) {

                $request = Request::create("http://localhost/unlisted-error", "GET", server: ["HTTP_ACCEPT" => "text/html"]);
                $this->app->instance("request", $request);
                $response = app(ExceptionHandler::class)->render($request, new HttpException($code, "INTERNAL_EXCEPTION_MESSAGE"));
                $html = $response->getContent();
                $reference = $request->attributes->get(ErrorReference::ATTRIBUTE)->id;
                $this->assertSame($code, $response->getStatusCode());
                $this->assertSame($reference, $response->headers->get("X-Error-ID"));
                $this->assertStringContainsString("Error {$code}", $html);
                $this->assertStringContainsString("<title>Error {$code}</title>", $html);
                $this->assertStringContainsString("class=\"fg-error-art__status\">{$code}</span>", $html);
                $this->assertStringContainsString($reference, $html);
                $this->assertStringNotContainsString("Shared/assets/errors/", $html);
                $this->assertStringNotContainsString("INTERNAL_EXCEPTION_MESSAGE", $html);
                $this->assertDoesNotMatchRegularExpression('/<(?:a|form)\b/', $html);

            }

        }finally {

            $this->app->instance("request", $original);

        }

    }

    public function test_unmarked_exception_messages_are_not_displayed(): void {

        $html = view("errors.500", ["msg" => "SQLSTATE private-password@example.test"])->render();

        $this->assertStringNotContainsString("SQLSTATE", $html);
        $this->assertStringNotContainsString("private-password@example.test", $html);

    }

    public function test_error_illustrations_are_local_svg_assets(): void {

        foreach([400, 401, 403, 404, 405, 419, 422, 429, 500, 503] as $status) {

            $relative = "Shared/assets/errors/{$status}.svg";
            $this->assertFileExists(public_path($relative));
            $svg = file_get_contents(public_path($relative));
            $this->assertStringContainsString("<svg", $svg);
            $this->assertDoesNotMatchRegularExpression("/<(?:script|foreignObject)\\b|(?:href|src)\\s*=\\s*[\"\\x27](?:https?:|\\/\\/|data:)/i", $svg);
            $this->assertStringContainsString(asset($relative), view("errors.{$status}")->render());

        }

    }

    public function test_the_shared_composer_uses_the_current_request_without_reusing_its_reference(): void {

        $original = $this->app->make("request");

        try {

            $first = Request::create("http://localhost/first-error");
            $this->app->instance("request", $first);
            $firstHtml = view("errors.404")->render();
            $firstReference = $first->attributes->get(ErrorReference::ATTRIBUTE)->id;
            $second = Request::create("http://localhost/second-error");
            $this->app->instance("request", $second);
            $secondHtml = view("errors.404")->render();
            $secondReference = $second->attributes->get(ErrorReference::ATTRIBUTE)->id;

            $this->assertNotSame($firstReference, $secondReference);
            $this->assertStringContainsString($firstReference, $firstHtml);
            $this->assertStringContainsString($secondReference, $secondHtml);
            $this->assertStringNotContainsString($firstReference, $secondHtml);

        }finally {

            $this->app->instance("request", $original);

        }

    }

    public function test_guest_complaint_csrf_page_keeps_its_context_after_company_resolution(): void {

        $request = $this->complaintRequest();
        $request->attributes->set("company", (object) ["slug" => "demo", "status" => "active"]);
        $original = $this->app->make("request");

        try {

            $this->app->instance("request", $request);
            $response = app(ExceptionHandler::class)->render($request, new TokenMismatchException);

            $this->assertSame(419, $response->getStatusCode());
            $this->assertGuestComplaintContext($response->getContent());

        }finally {

            $this->app->instance("request", $original);

        }

    }

    public function test_real_csrf_middleware_keeps_the_public_context_before_company_resolution(): void {

        $request = $this->complaintRequest();
        $session = $this->app->make("session")->driver("array");
        $session->start();
        $session->put("_token", "server-token-not-submitted");
        $request->setLaravelSession($session);
        $middleware = new class($this->app, $this->app->make(Encrypter::class)) extends VerifyCsrfToken {

            protected function runningUnitTests() {

                return false;

            }

        };

        $original = $this->app->make("request");

        try {

            $this->app->instance("request", $request);

            try {

                $middleware->handle($request, function() {

                    $this->fail("CSRF must reject the request before company.exists or the controller runs.");

                });

                $this->fail("Missing CSRF token must throw TokenMismatchException.");

            }catch(TokenMismatchException $exception) {

                $response = app(ExceptionHandler::class)->render($request, $exception);
                $this->assertSame(419, $response->getStatusCode());
                $this->assertNull($request->attributes->get("company"));
                $this->assertGuestComplaintContext($response->getContent());
                $reference = $request->attributes->get(ErrorReference::ATTRIBUTE)->id;
                $this->assertSame($reference, $response->headers->get("X-Error-ID"));
                $this->assertStringContainsString($reference, $response->getContent());

            }

        }finally {

            $this->app->instance("request", $original);

        }

    }

    private function complaintRequest(): Request {

        $request = Request::create("http://localhost/demo/book-complaints", "POST", server: ["HTTP_ACCEPT" => "text/html"]);
        $registered = Route::getRoutes()->getByName("guest.book_complaints.store");
        $this->assertNotNull($registered);
        $route = clone $registered;
        $route->bind($request);
        $request->setRouteResolver(static fn() => $route);

        return $request;

    }

    private function assertGuestComplaintContext(string $html): void {

        $this->assertStringContainsString("<title>Error 419</title>", $html);
        $this->assertStringContainsString("El acceso temporal terminó", $html);
        $this->assertStringContainsString("El acceso a este formulario terminó por seguridad. Revisa la información antes de enviarla de nuevo.", $html);
        $this->assertStringNotContainsString("fg-error-tip", $html);
        $this->assertDoesNotMatchRegularExpression('/<(?:a|form)\b/', $html);

    }

    public function test_framework_keeps_the_403_status_with_the_custom_page(): void {

        config()->set("app.debug", false);

        $request = Request::create("/restricted", "GET", server: ["HTTP_ACCEPT" => "text/html"]);
        $response = app(ExceptionHandler::class)->render($request, new HttpException(403));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString("No tienes acceso", $response->getContent());

    }

    public function test_default_json_error_messages_are_localized_and_custom_messages_are_preserved(): void {
        config()->set("app.debug", false);
        $request = Request::create("/solicitud", "GET", server: ["HTTP_ACCEPT" => "application/json"]);
        $handler = app(ExceptionHandler::class);

        foreach([
            [new AuthenticationException(), 401, "Inicia sesión para continuar."],
            [new AuthorizationException(), 403, "No tienes permiso para realizar esta acción."],
            [new InvalidSignatureException(), 403, "El enlace no es válido o ya venció."],
            [new NotFoundHttpException("The route solicitud could not be found."), 404, "El recurso solicitado no está disponible."],
            [new MethodNotAllowedHttpException(["POST"]), 405, "Esta acción no está disponible para la solicitud."],
            [new TokenMismatchException(), 419, "La sesión venció. Actualiza la página e inténtalo de nuevo."],
            [new HttpException(429), 429, "Realizaste demasiados intentos. Espera un momento y vuelve a intentarlo."],
            [new HttpException(500), 500, "Ocurrió un error interno. Inténtalo de nuevo."],
            [new NotFoundHttpException("La sucursal no está disponible."), 404, "La sucursal no está disponible."],
        ] as [$exception, $status, $message]) {
            $response = $handler->render($request, $exception);
            $this->assertSame($status, $response->getStatusCode());
            $this->assertSame($message, $response->getData(true)["message"]);
        }
    }

    public function test_json_errors_do_not_render_the_html_page(): void {

        config()->set("app.debug", false);

        $request = Request::create("/restricted", "GET", server: ["HTTP_ACCEPT" => "application/json"]);
        $response = app(ExceptionHandler::class)->render($request, new HttpException(403));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString("application/json", (string) $response->headers->get("Content-Type"));
        $this->assertStringNotContainsString("fg-error-page", $response->getContent());

    }

}
