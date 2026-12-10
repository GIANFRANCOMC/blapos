<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\System\{StockStatus, TranslationHelper};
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

}
