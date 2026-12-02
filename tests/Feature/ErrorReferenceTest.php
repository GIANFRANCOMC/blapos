<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\System\Concerns\{HandlesApiResponses, HandlesExceptions};
use App\Http\Controllers\System\Essentials\{ReportController};
use App\Http\Middleware\{ResolveTenant, TrustHosts};
use App\Services\System\Tenancy\{PlatformSupportService};
use Carbon\{Carbon};
use Exception;
use Illuminate\Contracts\Debug\{ExceptionHandler};
use Illuminate\Http\Exceptions\{HttpResponseException};
use Illuminate\Http\{Request};
use Illuminate\Log\{Logger};
use Illuminate\Support\Facades\{Log, Route};
use Illuminate\Testing\{TestResponse};
use Illuminate\Validation\{ValidationException};
use Monolog\Handler\{TestHandler};
use Monolog\{LogRecord, Logger as MonologLogger};
use PHPUnit\Framework\Attributes\{DataProvider};
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\{HttpException};
use Tests\{TestCase};
use WeakReference;

final class ErrorReferenceTest extends TestCase {

    private TestHandler $logs;

    protected function setUp(): void {

        parent::setUp();

        config()->set("app.debug", false);
        $this->withoutMiddleware([TrustHosts::class, ResolveTenant::class]);
        // Rendering error pages must not inspect a development landlord's support settings.
        $this->app->instance(PlatformSupportService::class, new class {

            public function contact(): array {

                return ["email" => "support@example.test", "phone" => "+51 900 000 000", "phone_href" => "+51900000000"];

            }

        });

        $this->logs = new TestHandler;
        Log::swap(new Logger(new MonologLogger("error-reference-test", [$this->logs])));

    }

    public static function errorResponses(): array {

        $cases = [];

        foreach([400, 401, 403, 404, 405, 419, 422, 429, 500, 503] as $status) {

            $cases["HTML {$status}"] = [$status, false];
            $cases["JSON {$status}"] = [$status, true];

        }

        return $cases;

    }

    public static function responseFormats(): array {

        return ["HTML" => [false], "JSON" => [true]];

    }

    public static function protocolHeaders(): array {

        return [
            "Retry-After" => [429, "Retry-After", "60"],
            "Allow" => [405, "Allow", "GET, HEAD"],
            "WWW-Authenticate" => [401, "WWW-Authenticate", "Bearer realm=\"Blapos\""],
        ];

    }

    public static function headJsonResponses(): array {

        return ["Laravel JSON" => [false], "Symfony JSON" => [true]];

    }

    #[DataProvider("headJsonResponses")]
    public function test_head_json_errors_keep_an_empty_body_and_correlate_the_header_and_log(bool $symfony): void {

        Route::get("/_tests/error-reference/head", static fn() => $symfony
            ? new \Symfony\Component\HttpFoundation\JsonResponse(["bool" => false, "msg" => "Operación no autorizada"], 403, ["Content-Length" => "7", "Allow" => "GET, HEAD"])
            : response()->json(["bool" => false, "msg" => "Operación no autorizada"], 403, ["Content-Length" => "7", "Allow" => "GET, HEAD"]));

        $response = $this->head("/_tests/error-reference/head", ["Accept" => "application/json"])->assertStatus(403);
        $this->assertSame("", $response->getContent());
        $response->assertHeaderMissing("Content-Length")->assertHeader("Allow", "GET, HEAD");
        $reference = (string) $response->headers->get("X-Error-ID");
        $this->assertUuid($reference);
        $this->assertUncacheable($response);
        $context = $this->assertSingleLog($reference, 403);
        $this->assertSame("HEAD", $context["method"]);

    }

    #[DataProvider("errorResponses")]
    public function test_http_errors_have_one_server_reference_in_the_response_and_log(int $status, bool $json): void {

        Route::get("/_tests/error-reference/abort", fn() => abort($status))
            ->name("tests.error-reference.abort");

        $response = $this->get("/_tests/error-reference/abort", ["Accept" => $json ? "application/json" : "text/html"]);
        $response->assertStatus($status);
        $reference = $this->assertReference($response, $json);
        $context = $this->assertSingleLog($reference, $status);

        $this->assertSame("GET", $context["method"]);
        $this->assertSame("tests.error-reference.abort", $context["route_name"]);
        $this->assertSame("_tests/error-reference/abort", $context["route_template"]);
        $this->assertIsString($context["exception_class"]);

    }

    public function test_the_html_error_view_receives_the_same_reference_as_the_header(): void {

        $viewReference = null;
        view()->composer(["errors.*", "errors::*"], function($view) use (&$viewReference) {

            if(in_array($view->name(), ["errors.403", "errors::403"], true)) {

                $viewReference = $view->getData()["errorReference"] ?? null;

            }

        });

        Route::get("/_tests/error-reference/view", fn() => abort(403));

        $response = $this->get("/_tests/error-reference/view");
        $reference = $this->assertReference($response);

        $this->assertIsString($viewReference);
        $this->assertSame($reference, $viewReference);
        $this->assertArrayNotHasKey("errorReference", view()->getShared());

    }

    public function test_unknown_routes_receive_a_reference_without_resolving_a_tenant(): void {

        $response = $this->getJson("/_tests/error-reference/route-that-does-not-exist");
        $response->assertStatus(404);
        $context = $this->assertSingleLog($this->assertReference($response, true), 404);

        $this->assertNull($context["route_name"] ?? null);
        $this->assertNull($context["route_template"] ?? null);

    }

    public function test_errors_returned_by_tenant_middleware_are_correlated_before_routing(): void {

        $this->app->instance(ResolveTenant::class, new class {

            public function handle(Request $request, \Closure $next) {

                return response()->json(["message" => "El acceso no está disponible."], 403);

            }

        });

        $response = $this->getJson("/_tests/error-reference/middleware-rejection");
        $response->assertStatus(403)->assertJsonPath("message", "El acceso no está disponible.");
        $context = $this->assertSingleLog($this->assertReference($response, true), 403);

        $this->assertNull($context["route_name"] ?? null);
        $this->assertNull($context["route_template"] ?? null);

    }

    public function test_json_validation_keeps_its_message_and_field_errors(): void {

        Route::post("/_tests/error-reference/validation", function() {

            throw ValidationException::withMessages(["name" => ["Campo obligatorio."]]);

        });

        $response = $this->postJson("/_tests/error-reference/validation", []);
        $response->assertStatus(422)
            ->assertJsonPath("message", "Campo obligatorio.")
            ->assertJsonPath("errors.name.0", "Campo obligatorio.");

        $this->assertSingleLog($this->assertReference($response, true), 422);

    }

    public function test_direct_json_errors_keep_the_existing_business_contract(): void {

        $payload = [
            "bool" => false,
            "msg" => "No puedes completar esta operación.",
            "message" => "Solicita acceso al responsable.",
            "status" => "blocked",
            "errors" => ["permission" => ["Acceso denegado."]],
        ];

        Route::get("/_tests/error-reference/direct-json", fn() => response()->json($payload, 403, [
            "Cache-Control" => "public, max-age=600",
            "ETag" => "\"cached-error\"",
            "Last-Modified" => "Wed, 21 Oct 2015 07:28:00 GMT",
        ]));

        $response = $this->getJson("/_tests/error-reference/direct-json");
        $response->assertStatus(403)->assertJson($payload);

        $this->assertSingleLog($this->assertReference($response, true), 403);
        $this->assertUncacheable($response);

    }

    public function test_http_response_exceptions_keep_the_existing_json_payload(): void {

        $payload = ["bool" => false, "msg" => "Operación no permitida.", "status" => 7];

        Route::get("/_tests/error-reference/response-exception", function() use ($payload) {

            throw new HttpResponseException(response()->json($payload, 403));

        });

        $response = $this->getJson("/_tests/error-reference/response-exception");
        $response->assertStatus(403)->assertJson($payload);

        $this->assertSingleLog($this->assertReference($response, true), 403);

    }

    public function test_custom_exception_renderers_receive_a_reference(): void {

        app(ExceptionHandler::class)->renderable(function(ErrorReferenceRendererException $exception, Request $request) {

            return response()->json(["bool" => false, "msg" => "La operación está bloqueada."], 409);

        });

        Route::get("/_tests/error-reference/custom-renderer", function() {

            throw new ErrorReferenceRendererException("Private renderer diagnostic");

        });

        $response = $this->getJson("/_tests/error-reference/custom-renderer");
        $response->assertStatus(409)->assertJsonPath("msg", "La operación está bloqueada.");

        $this->assertSingleLog($this->assertReference($response, true), 409);

    }

    public function test_direct_html_error_views_show_the_same_reference_as_the_header(): void {

        Route::get("/_tests/error-reference/direct-html", fn() => response()->view("errors.403", [], 403));

        $response = $this->get("/_tests/error-reference/direct-html");
        $response->assertStatus(403);

        $this->assertSingleLog($this->assertReference($response), 403);
        $this->assertArrayNotHasKey("errorReference", view()->getShared());

    }

    public function test_client_headers_input_and_manual_response_ids_cannot_choose_the_reference(): void {

        $forged = "11111111-1111-4111-8111-111111111111";

        Route::post("/_tests/error-reference/forged", fn() => response()
            ->json(["bool" => false, "error_id" => $forged], 403)
            ->header("X-Error-ID", $forged)
        );

        $response = $this->postJson("/_tests/error-reference/forged?error_id={$forged}", [
            "error_id" => $forged,
            "errorReference" => $forged,
        ], ["X-Error-ID" => $forged, "X-Request-ID" => $forged]);

        $response->assertStatus(403)->assertJsonPath("bool", false);
        $reference = $this->assertReference($response, true);

        $this->assertNotSame($forged, $reference);
        $this->assertSingleLog($reference, 403);

    }

    public function test_consecutive_requests_receive_distinct_references_without_shared_view_state(): void {

        Route::get("/_tests/error-reference/repeated", fn() => abort(500));

        $first = $this->get("/_tests/error-reference/repeated");
        $firstReference = $this->assertReference($first);
        $second = $this->get("/_tests/error-reference/repeated");
        $secondReference = $this->assertReference($second);

        $this->assertNotSame($firstReference, $secondReference);
        $this->assertStringNotContainsString($firstReference, $second->getContent());
        $this->assertArrayNotHasKey("errorReference", view()->getShared());
        $records = $this->logs->getRecords();
        $this->assertCount(2, $records);
        $this->assertSame([$firstReference, $secondReference], array_map(
            fn(LogRecord $record) => $record->context["error_id"],
            $records
        ));

    }

    public function test_runtime_exception_report_and_render_produce_one_safe_log(): void {

        Route::post("/_tests/error-reference/orders/{order}/failure", function(string $order) {

            throw new RuntimeException("SQLSTATE private-exception-query password=private-password");

        })->name("tests.error-reference.failure");

        $response = $this->postJson("/_tests/error-reference/orders/private-order-number/failure?token=private-query-token", [
            "password" => "private-password",
            "token" => "private-body-token",
            "body" => "private-request-body",
        ], ["Authorization" => "Bearer private-bearer-token"]);

        $response->assertStatus(500);
        $context = $this->assertSingleLog($this->assertReference($response, true), 500);

        $this->assertSame("POST", $context["method"]);
        $this->assertSame("tests.error-reference.failure", $context["route_name"]);
        $this->assertSame("_tests/error-reference/orders/{order}/failure", $context["route_template"]);
        $this->assertSame(RuntimeException::class, $context["exception_class"]);
        $this->assertIsString($context["file"]);
        $file = str_replace("\\", "/", $context["file"]);
        $this->assertStringNotContainsString(str_replace("\\", "/", base_path()), $file);
        $this->assertFalse(str_starts_with($file, "/"));
        $this->assertDoesNotMatchRegularExpression("/^[a-z]:/i", $file);
        $this->assertIsInt($context["line"]);
        $this->assertGreaterThan(0, $context["line"]);

        $serialized = json_encode($context, JSON_THROW_ON_ERROR);

        foreach(["private-", "SQLSTATE", "Authorization", "password", "token"] as $sensitive) {

            $this->assertStringNotContainsString($sensitive, $serialized);
            $this->assertStringNotContainsString($sensitive, $response->getContent());

        }

        foreach(["exception", "trace", "message", "request", "url", "query", "body"] as $key) {

            $this->assertArrayNotHasKey($key, $context);

        }

    }

    #[DataProvider("responseFormats")]
    public function test_production_never_exposes_exception_details_even_when_debug_is_enabled(bool $json): void {

        $this->app->detectEnvironment(fn() => "production");
        config()->set(["app.env" => "production", "app.debug" => true]);

        Route::get("/_tests/error-reference/production-debug", function() {

            throw new RuntimeException("private-production-diagnostic");

        });

        $response = $this->get("/_tests/error-reference/production-debug", ["Accept" => $json ? "application/json" : "text/html"]);
        $response->assertStatus(500);
        $this->assertSingleLog($this->assertReference($response, $json), 500);
        $this->assertStringNotContainsString("private-production-diagnostic", $response->getContent());

        if($json) {

            foreach(["exception", "file", "line", "trace"] as $key) {

                $this->assertArrayNotHasKey($key, $response->json());

            }

        }

    }

    #[DataProvider("responseFormats")]
    public function test_staging_never_exposes_exception_details_when_debug_is_enabled(bool $json): void {

        $this->app->detectEnvironment(fn() => "staging");
        config()->set(["app.env" => "staging", "app.debug" => true]);
        Route::get("/_tests/error-reference/staging-debug", static function() {

            throw new RuntimeException("private-staging-diagnostic");

        });

        $response = $this->get("/_tests/error-reference/staging-debug", ["Accept" => $json ? "application/json" : "text/html"]);
        $response->assertStatus(500);
        $this->assertSingleLog($this->assertReference($response, $json), 500);
        $this->assertStringNotContainsString("private-staging-diagnostic", $response->getContent());

        if($json) {

            foreach(["exception", "file", "line", "trace"] as $key) $this->assertArrayNotHasKey($key, $response->json());

        }

    }

    #[DataProvider("responseFormats")]
    public function test_local_debugging_keeps_runtime_diagnostics_and_the_reference_header(bool $json): void {

        $this->app->detectEnvironment(fn() => "local");
        config()->set(["app.env" => "local", "app.debug" => true]);

        Route::get("/_tests/error-reference/local-debug", function() {

            throw new RuntimeException("local-debug-diagnostic");

        });

        $response = $this->get("/_tests/error-reference/local-debug", ["Accept" => $json ? "application/json" : "text/html"]);
        $response->assertStatus(500);
        $reference = (string) $response->headers->get("X-Error-ID");
        $this->assertUuid($reference);
        $this->assertStringContainsString("local-debug-diagnostic", $response->getContent());
        $this->assertSingleLog($reference, 500);

        if($json) {

            $response->assertJsonPath("error_id", $reference);

        }

    }

    #[DataProvider("protocolHeaders")]
    public function test_error_caching_is_disabled_without_losing_protocol_headers(int $status, string $header, string $value): void {

        Route::get("/_tests/error-reference/protocol-headers", function() use ($status, $header, $value) {

            throw new HttpException($status, "", null, [
                $header => $value,
                "Cache-Control" => "public, max-age=600",
                "ETag" => "\"cached-error\"",
                "Last-Modified" => "Wed, 21 Oct 2015 07:28:00 GMT",
            ]);

        });

        $response = $this->getJson("/_tests/error-reference/protocol-headers");
        $response->assertStatus($status)->assertHeader($header, $value);

        $this->assertSingleLog($this->assertReference($response, true), $status);
        $this->assertUncacheable($response);

    }

    public function test_successful_responses_do_not_receive_an_error_reference_or_error_log(): void {

        Route::get("/_tests/error-reference/success", fn() => response()->json(["bool" => true]));

        $response = $this->getJson("/_tests/error-reference/success");
        $response->assertOk()->assertExactJson(["bool" => true])->assertHeaderMissing("X-Error-ID");

        $this->assertCount(0, $this->logs->getRecords());

    }

    public function test_rendered_exceptions_are_not_retained_by_the_shared_handler(): void {

        $request = Request::create("/_tests/error-reference/release", "GET", server: ["HTTP_ACCEPT" => "application/json"]);
        $exception = new RuntimeException("must-not-be-retained");
        $weak = WeakReference::create($exception);
        $response = app(ExceptionHandler::class)->render($request, $exception);

        $this->assertSame(500, $response->getStatusCode());
        unset($response, $exception);
        gc_collect_cycles();

        $this->assertNull($weak->get(), "Request metadata must not retain the WeakMap's Throwable key in a long-lived worker.");

    }

    public function test_adding_a_json_reference_removes_an_outdated_content_length(): void {

        Route::get("/_tests/error-reference/content-length", fn() => response()->json([
            "bool" => false, "msg" => "Acceso restringido",
        ], 403, ["Content-Length" => "7"]));

        $response = $this->getJson("/_tests/error-reference/content-length");
        $response->assertStatus(403)->assertHeaderMissing("Content-Length")->assertJsonPath("msg", "Acceso restringido");
        $this->assertReference($response, true);

    }

    public function test_empty_json_objects_receive_a_reference(): void {

        Route::get("/_tests/error-reference/empty-object", fn() => response()->json((object) [], 403));

        $response = $this->getJson("/_tests/error-reference/empty-object");
        $response->assertStatus(403);
        $this->assertReference($response, true);

    }

    public function test_reference_does_not_convert_nested_json_objects_with_numeric_keys_to_lists(): void {

        Route::get("/_tests/error-reference/numeric-object", fn() => response()->json([
            "bool" => false, "data" => (object) ["0" => (object) ["0" => "kept"]],
        ], 403));

        $response = $this->getJson("/_tests/error-reference/numeric-object");
        $response->assertStatus(403);
        $this->assertReference($response, true);
        $payload = json_decode($response->getContent());
        $this->assertIsObject($payload->data);
        $this->assertIsObject($payload->data->{"0"});
        $this->assertSame("kept", $payload->data->{"0"}->{"0"});

    }

    public function test_json_lists_keep_their_shape_and_use_the_reference_header(): void {

        Route::get("/_tests/error-reference/list", fn() => response()->json(["first", "second"], 403));

        $response = $this->getJson("/_tests/error-reference/list");
        $response->assertStatus(403)->assertExactJson(["first", "second"]);
        $this->assertUuid((string) $response->headers->get("X-Error-ID"));

    }

    public function test_expired_report_links_keep_their_public_explanation_and_status(): void {

        Route::get("/_tests/error-reference/report", [ReportController::class, "sale"]);
        $response = $this->get("/_tests/error-reference/report?".http_build_query([
            "document" => base64_encode("7"), "type" => base64_encode("a4"), "expdt" => base64_encode("2000-01-01"),
        ]));

        $response->assertStatus(500)->assertSeeText("El enlace ha caducado. Por favor, solicita uno nuevo.");
        $this->assertSingleLog($this->assertReference($response), 500);

    }

    public function test_malformed_report_expiration_has_a_safe_message_without_internal_details(): void {

        Route::get("/_tests/error-reference/report-date", [ReportController::class, "sale"]);
        $response = $this->get("/_tests/error-reference/report-date?".http_build_query([
            "document" => base64_encode("7"), "type" => base64_encode("a4"), "expdt" => base64_encode("private-invalid-expiration"),
        ]));

        $response->assertStatus(500)->assertSeeText("El enlace no es válido. Solicita uno nuevo a quien te lo compartió.");
        $response->assertDontSee("private-invalid-expiration")->assertDontSee("(expdt)");
        $this->assertSingleLog($this->assertReference($response), 500);
        $this->assertStringNotContainsString("private-invalid-expiration", json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR));

    }

    public function test_unexpected_report_date_failure_returns_the_safe_page_instead_of_concatenating_an_array(): void {

        Route::get("/_tests/error-reference/report-date-failure", static function(Request $request) {

            try {

                Carbon::setTestNow(static function() {

                    throw new Exception("private-date-failure");

                });

                return app(ReportController::class)->sale($request);

            }finally {

                Carbon::setTestNow();

            }

        });

        $response = $this->get("/_tests/error-reference/report-date-failure?".http_build_query([
            "document" => base64_encode("7"), "type" => base64_encode("a4"), "expdt" => base64_encode("2099-01-01"),
        ]));

        $response->assertStatus(500)->assertSeeText("El enlace no es válido. Solicita uno nuevo a quien te lo compartió.");
        $response->assertDontSee("private-date-failure")->assertDontSee("(expdt)");
        $this->assertSingleLog($this->assertReference($response), 500);

    }

    public function test_controller_exception_trait_uses_safe_recovery_copy_and_one_reference(): void {

        Route::get("/_tests/error-reference/controller-trait", static function() {

            $controller = new class {

                use HandlesApiResponses, HandlesExceptions;

                protected function getTranslationNamespace(): string {

                    return "System.Essentials.report";

                }

                public function fail() {

                    return $this->handleException(new RuntimeException("private-controller-password"), "generate");

                }

            };

            return $controller->fail();

        });

        $response = $this->getJson("/_tests/error-reference/controller-trait");
        $response->assertStatus(500)->assertJsonPath("bool", false);
        $this->assertStringContainsString("Revisa su estado antes de volver a intentarlo.", $response->json("msg"));
        $this->assertStringNotContainsString("private-controller-password", $response->getContent());
        $this->assertSingleLog($this->assertReference($response, true), 500);

    }

    private function assertReference(TestResponse $response, bool $json = false): string {

        $reference = (string) $response->headers->get("X-Error-ID");
        $this->assertUuid($reference);

        if($json) {

            $response->assertJsonPath("error_id", $reference);

        }else {

            $this->assertStringContainsString($reference, $response->getContent());

        }

        return $reference;

    }

    private function assertUuid(string $reference): void {

        $this->assertMatchesRegularExpression(
            "/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i",
            $reference
        );

    }

    private function assertUncacheable(TestResponse $response): void {

        $this->assertTrue($response->headers->hasCacheControlDirective("no-store"));
        $this->assertTrue($response->headers->hasCacheControlDirective("private"));
        $this->assertFalse($response->headers->hasCacheControlDirective("public"));
        $response->assertHeader("Pragma", "no-cache")
            ->assertHeaderMissing("ETag")
            ->assertHeaderMissing("Last-Modified");

    }

    private function assertSingleLog(string $reference, int $status): array {

        $records = $this->logs->getRecords();
        $this->assertCount(1, $records, "Cada respuesta de error debe generar un único registro seguro.");
        $this->assertSame("http_error", $records[0]->message);
        $this->assertSame($status >= 500 ? "ERROR" : "WARNING", $records[0]->level->getName());
        $context = $records[0]->context;

        foreach(["error_id", "status", "method"] as $key) {

            $this->assertArrayHasKey($key, $context);

        }

        $this->assertSame($reference, $context["error_id"]);

        $this->assertSame($status, $context["status"]);

        return $context;

    }

}

final class ErrorReferenceRendererException extends RuntimeException {

}
