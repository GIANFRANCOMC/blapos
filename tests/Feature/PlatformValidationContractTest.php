<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\Platform\{ExportHttpErrorsRequest, HttpErrorTenantOptionsRequest, ListHttpErrorsRequest, PlatformFormFields, UpdatePlatformAnnouncementStatusRequest};
use App\Models\System\Tenancy\{PlatformUser, TenantAnnouncement, TenantDatabase};
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class PlatformValidationContractTest extends TestCase {

    public function test_every_published_text_limit_and_validation_message_match_the_server(): void {

        $payloads = [
            PlatformFormFields::LOGIN => ["email" => "correo@example.test", "password" => "base"],
            PlatformFormFields::PROFILE => ["name" => "Operador", "email" => "correo@example.test", "current_password" => "base"],
            PlatformFormFields::PROVISION => ["slug" => "empresa", "document_number" => "123-A", "commercial_name" => "Empresa", "legal_name" => "Empresa SAC", "admin_name" => "Operador", "admin_email" => "correo@example.test", "admin_password" => "PruebaSegura1!", "admin_password_confirmation" => "PruebaSegura1!"],
            PlatformFormFields::TENANT_FILTERS => ["search" => "Empresa"],
            PlatformFormFields::TENANT_STATUS => ["status" => "suspended", "reason" => "Motivo"],
            PlatformFormFields::ANNOUNCEMENT => ["title" => "Aviso", "message" => "Mensaje", "severity" => "info"],
            PlatformFormFields::TENANT_OPTIONS => ["q" => "Empresa"],
        ];
        foreach($payloads as $form => $base) {
            $rules = PlatformFormFields::rules($form);
            $messages = PlatformFormFields::messages($form);
            foreach(PlatformFormFields::forClient($form)["fields"] as $field => $metadata) {
                $limit = $metadata["maxLength"] ?? null;
                if($limit === null || !isset($rules[$field])) continue;
                $this->assertContains("max:".$limit, $rules[$field], $form.".".$field);
                $string = match(true) {
                    ($metadata["format"] ?? null) === "email" => $this->emailOfLength($limit),
                    str_contains($field, "password") => "PruebaSegura1!".str_repeat("x", $limit - strlen("PruebaSegura1!")),
                    isset($metadata["regex"]) => str_repeat("a", $limit),
                    default => str_repeat("🙂", $limit),
                };
                $values = array_replace($base, [$field => $string]);
                if(in_array("confirmed", $rules[$field], true)) $values[$field."_confirmation"] = $string;
                $this->assertTrue(Validator::make($values, $rules, $messages)->passes(), $form.".".$field);
                $values[$field] = str_contains($string, "@") ? "e".$string : $string."a";
                if(in_array("confirmed", $rules[$field], true)) $values[$field."_confirmation"] = $values[$field];
                $expected = str_replace(":max", (string) $limit, $metadata["messages"]["maxLength"]);
                $this->assertSame($expected, Validator::make($values, $rules, $messages)->errors()->first($field), $form.".".$field);
            }
        }

    }

    private function emailOfLength(int $length): string {

        $prefix = str_repeat("a", 30)."@".str_repeat("b", 55).".".str_repeat("c", 55).".";
        $suffix = ".com";

        return $prefix.str_repeat("d", $length - strlen($prefix.$suffix)).$suffix;

    }

    public function test_dates_status_and_module_count_keep_the_laravel_rules_and_copy(): void {

        $filters = PlatformFormFields::forClient(PlatformFormFields::HTTP_FILTERS)["fields"];
        $this->assertSame([400, 599], [$filters["code"]["min"], $filters["code"]["max"]]);
        foreach([new ListHttpErrorsRequest, new ExportHttpErrorsRequest] as $request) {
            $request->merge(["date_from" => "2026-12-07"]);
            $errors = Validator::make(["code" => 399, "date_from" => "2026-12-07", "date_to" => "2026-12-06"], $request->rules(), $request->messages())->errors();
            $this->assertSame("El código debe estar entre 400 y 599.", $errors->first("code"));
            $this->assertSame("La fecha final debe ser igual o posterior a la inicial.", $errors->first("date_to"));
        }
        $limit = PlatformFormFields::forClient(PlatformFormFields::MODULES)["fields"]["modules"]["maxItems"];
        $rules = PlatformFormFields::rules(PlatformFormFields::MODULES);
        $messages = PlatformFormFields::messages(PlatformFormFields::MODULES);
        $this->assertTrue(Validator::make(["modules" => range(1, $limit)], $rules, $messages)->passes());
        $this->assertSame("Selecciona ".$limit." módulos o menos.", Validator::make(["modules" => range(1, $limit + 1)], $rules, $messages)->errors()->first("modules"));
        $this->assertSame("Selecciona cada módulo una sola vez.", Validator::make(["modules" => [1, 1]], $rules, $messages)->errors()->first("modules.0"));

    }

    public function test_login_checks_the_published_limit_before_any_credential_lookup(): void {

        $url = "http://app.blapos.test/login";
        $this->get($url)->assertOk()->assertSee('<html lang="es">', false)->assertSee("platform-login-form")->assertSee("maxLength");
        $limit = PlatformFormFields::forClient(PlatformFormFields::LOGIN)["fields"]["password"]["maxLength"];
        $this->postJson($url, ["email" => "correo@example.test", "password" => str_repeat("a", $limit + 1)])
            ->assertUnprocessable()->assertJsonPath("errors.password.0", "Usa ".$limit." caracteres o menos.");

    }

    public function test_http_filter_requests_normalize_only_their_own_inputs_and_reject_export_page_tokens(): void {

        $uuid = "11111111-1111-4111-8111-111111111111";
        $filters = ["uuid" => " ".$uuid." ", "date_from" => " 2026-12-07 ", "date_to" => " 2026-12-08 "];
        $normalized = ["uuid" => $uuid, "date_from" => "2026-12-07", "date_to" => "2026-12-08"];

        foreach([
            [new ListHttpErrorsRequest, $filters + ["cursor" => " test-page ", "per_page" => 50], $normalized + ["cursor" => "test-page", "per_page" => 50]],
            [new ExportHttpErrorsRequest, $filters, $normalized],
            [new HttpErrorTenantOptionsRequest, ["q" => " empresa ", "cursor" => " test-page ", "per_page" => 25], ["q" => "empresa", "cursor" => " test-page ", "per_page" => 25]],
        ] as [$request, $input, $expected]) {

            $request->setContainer(app())->setRedirector(app("redirect"))->merge($input);
            $request->attributes->set("platformUser", new PlatformUser);
            $request->validateResolved();
            $this->assertEquals($expected, $request->validated());

        }

        $export = new ExportHttpErrorsRequest;
        $export->setContainer(app())->setRedirector(app("redirect"))->merge($filters + ["cursor" => "test-page", "per_page" => 25]);
        $export->attributes->set("platformUser", new PlatformUser);

        try {

            $export->validateResolved();
            $this->fail("La exportación debe rechazar los parámetros de paginación.");

        }catch(ValidationException $exception) {

            $this->assertSame([
                "cursor" => ["Este filtro no está disponible."],
                "per_page" => ["Este filtro no está disponible."],
            ], $exception->errors());

        }

    }

    public function test_another_tenants_announcement_is_rejected_before_validating_its_payload(): void {

        $tenant = new TenantDatabase;
        $tenant->id = 10;
        $announcement = new TenantAnnouncement;
        $announcement->tenant_database_id = 20;
        $route = new Route("PATCH", "tenants/{tenant}/announcements/{announcement}", []);
        $request = UpdatePlatformAnnouncementStatusRequest::create("/tenants/10/announcements/7", "PATCH");
        $route->bind($request);
        $route->setParameter("tenant", $tenant);
        $route->setParameter("announcement", $announcement);
        $request->setRouteResolver(static fn() => $route);
        $this->assertFalse($request->authorize());
        $request->attributes->set("platformUser", new PlatformUser);

        $this->expectException(NotFoundHttpException::class);
        $request->authorize();

    }

}
