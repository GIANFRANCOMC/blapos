<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\System\{ApiResponse, StockStatus, TranslationHelper};
use App\Models\System\Tenancy\TenantDatabase;
use App\Services\System\Tenancy\TenantAdministrationService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SpanishLocalizationTest extends TestCase {

    public function test_laravel_returns_spanish_validation_errors_and_summary(): void {
        $validator = Validator::make(["color" => "inválido"], [
            "color" => "hex_color",
            "email" => "required",
            "password" => "required",
        ]);
        $exception = new ValidationException($validator);

        $this->assertSame("es", app()->getLocale());
        $this->assertSame("es", app()->getFallbackLocale());
        $this->assertSame("Ingresa un código de color hexadecimal válido. (y 2 errores más)", $exception->getMessage());
        $this->assertSame(["Es obligatorio."], $exception->errors()["email"]);
        $this->assertSame("La contraseña es incorrecta.", __("auth.password"));
        $this->assertSame("El enlace para restablecer la contraseña no es válido.", __("passwords.token"));
    }

    public function test_unavailable_translations_fall_back_to_spanish(): void {
        app()->setLocale("fr");

        try {
            $this->assertSame("Agotado", StockStatus::Empty->label());
            $this->assertSame("Stock actualizado exitosamente", TranslationHelper::getWithFallback("System.Warehouses.stock_management", "created"));
            $this->assertSame("No autorizado para realizar esta acción", TranslationHelper::getWithFallback("System.Warehouses.stock_management", "unauthorized"));
            $this->assertSame("Registro creado exitosamente", TranslationHelper::getWithFallback("System.Test.unknown_entity", "created"));
            $this->assertSame("No se pudo atender la solicitud.", TranslationHelper::getWithFallback("System.Test.unknown_entity", "unknown_message"));
        }finally {
            app()->setLocale("es");
        }
    }

    public function test_default_api_messages_are_spanish_and_keep_the_response_contract(): void {
        $notFound = ApiResponse::notFound();
        $this->assertSame(404, $notFound->getStatusCode());
        $this->assertSame([
            "bool" => false,
            "msg" => "El recurso solicitado no está disponible.",
        ], $notFound->getData(true));

        $errors = ["branch" => ["Selecciona una sucursal."]];
        $invalid = ApiResponse::validationError($errors);
        $this->assertSame(422, $invalid->getStatusCode());
        $this->assertSame([
            "bool" => false,
            "msg" => "Revisa los datos ingresados.",
            "errors" => $errors,
        ], $invalid->getData(true));

        $record = ["id" => 7];
        $created = ApiResponse::created($record, resourceKey: "item");
        $this->assertSame(200, $created->getStatusCode());
        $this->assertSame([
            "bool" => true,
            "msg" => "Registro creado correctamente.",
            "item" => $record,
        ], $created->getData(true));
        $this->assertSame("Registro actualizado correctamente.", ApiResponse::updated()->getData(true)["msg"]);
        $this->assertSame("Actualización lista.", ApiResponse::updated(message: "Actualización lista.")->getData(true)["msg"]);
    }

    public function test_platform_localizes_generated_status_reasons_without_changing_saved_diagnostics(): void {
        $administration = app(TenantAdministrationService::class);

        foreach([
            ["provisioning_failed", "Database connection failed.", "No se pudo preparar el cliente. Revisa el diagnóstico antes de reintentar."],
            ["maintenance", "La restauración falló: Unknown database.", "No se pudo restaurar el respaldo. El cliente sigue en mantenimiento."],
            ["maintenance", "Mantenimiento programado por el equipo de guardia.", "Mantenimiento programado por el equipo de guardia."],
            ["provisioning", "Preparando la base de datos.", "Preparando la base de datos."],
        ] as [$status, $reason, $publicReason]) {
            $tenant = new TenantDatabase(["status" => $status, "status_reason" => $reason]);
            $tenant->setRelation("domains", collect());
            $data = $administration->serialize($tenant);
            $this->assertSame($status, $data["status"]);
            $this->assertSame($publicReason, $data["status_reason"]);
            $this->assertSame($reason, $tenant->status_reason);
        }
    }

}
