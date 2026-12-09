<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Catalogs\Offerings\{OfferingValidation};
use App\Rules\System\Catalogs\{ValidEan13};

/** The public rules do not contain references, permission checks or database queries. */
final class ProductServiceValidation {

    public const INTERNAL_CODE_PATTERN = '[A-Za-z0-9._-]+';
    public const INTERNAL_CODE_LENGTH = 50;
    public const NAME_LENGTH = 100;
    public const DESCRIPTION_LENGTH = 100;
    public const SERVICE_DURATION_MIN = 1;
    public const SERVICE_DURATION_MAX = 10080;

    private static function commonFields(): array {
        $maximum = Numbers::maxValue();
        return [
            "internal_code" => self::text(true, self::INTERNAL_CODE_LENGTH, "Ingresa el código interno o usa Generar."),
            "name" => self::text(true, self::NAME_LENGTH, "Completa el nombre."),
            "description" => self::text(false, self::DESCRIPTION_LENGTH),
            "price" => self::number("number", true, Numbers::decimalStep(), $maximum),
            "min_price" => self::number("number", false, 0, $maximum),
            "max_price" => self::number("number", false, 0, $maximum),
            "currency_id" => self::field("integer", true, "Selecciona la moneda del precio de venta."),
            "price_includes_tax" => self::field("boolean", false),
            "igv_exempt" => self::field("boolean", false),
            "commission_type" => [...self::field("string", false, "Selecciona un tipo de comisión."), "allowedValues" => ["none", "percentage", "fixed"]],
            "commission_value" => self::number("number", false, 0, $maximum),
            "expires_at" => [...self::field("date", false), "format" => "date", "messages" => ["date" => "Ingresa una fecha válida."]],
            "status" => [...self::field("string", true, "Selecciona el estado."), "allowedValues" => ["active", "inactive"]],
        ];
    }

    public static function productFields(bool $creating): array {
        $fields = self::commonFields();
        $fields["commission_type"]["required"] = true;
        $fields["commission_type"]["nullable"] = false;
        $fields["internal_code"]["regex"] = '^'.self::INTERNAL_CODE_PATTERN.'$';
        $fields["internal_code"]["messages"]["regex"] = "Usa letras, números, puntos, guiones o guiones bajos.";
        $fields["name"]["messages"]["required"] = "Ingresa el nombre del producto.";
        $fields["barcode"] = [
            ...self::text(true, ValidEan13::LENGTH, "Ingresa el código de barras o usa Generar."),
            "minLength" => ValidEan13::LENGTH, "format" => "digits",
            "messages" => ["required" => "Ingresa el código de barras o usa Generar.", "type" => ValidEan13::FORMAT_MESSAGE,
                "digits" => ValidEan13::FORMAT_MESSAGE, "exactLength" => ValidEan13::FORMAT_MESSAGE,
                "minLength" => ValidEan13::FORMAT_MESSAGE, "maxLength" => ValidEan13::FORMAT_MESSAGE, "checksum" => ValidEan13::CHECK_MESSAGE],
        ];
        $fields["brand_id"] = self::field("integer", false);
        $fields["categories"] = [...self::field("array", false), "maxItems" => 50,
            "messages" => ["type" => "Selecciona categorías válidas.", "maxItems" => "Selecciona como máximo :max categorías."]];
        $fields["inventory"] = [...self::field("array", true), "maxItems" => 200,
            "messages" => ["required" => "Debe existir al menos un almacén activo para registrar el producto.",
                "type" => "Selecciona almacenes válidos.", "maxItems" => "Selecciona como máximo :max almacenes."]];
        $fields["inventory.*.warehouse_id"] = self::field("integer", true);
        $fields["inventory.*.minimum_stock"] = self::number("number", true, 0, $fields["price"]["max"]);
        $fields["see_my_web"] = self::field("boolean", true);
        $fields["see_my_web_price"] = self::field("boolean", true);
        if($creating) {
            $fields["inventory.*.initial_stock"] = $fields["inventory.*.minimum_stock"];
            $fields["expires_at"]["minDate"] = today()->toDateString();
            $fields["expires_at"]["messages"]["minDate"] = "Elige hoy o una fecha futura.";
        }
        return $fields;
    }

    public static function serviceFields(): array {
        $fields = self::commonFields();
        $fields["internal_code"]["regex"] = '^[^\s\p{Z}]+$';
        $fields["internal_code"]["messages"]["regex"] = "Escribe el código sin espacios.";
        $fields["name"]["messages"]["required"] = "Ingresa el nombre del servicio.";
        $fields["estimated_duration_minutes"] = self::number("integer", false, self::SERVICE_DURATION_MIN, self::SERVICE_DURATION_MAX);
        $fields["capacity_control_enabled"] = self::field("boolean", false);
        $fields["capacity_limit"] = self::number("integer", false, OfferingValidation::CAPACITY_MIN, OfferingValidation::CAPACITY_MAX);
        $fields["capacity_limit"]["messages"]["required"] = OfferingValidation::CAPACITY_REQUIRED;
        return $fields;
    }

    public static function forClient(array $fields): array {
        return ["version" => 1, "fields" => $fields];
    }

    public static function rules(array $definition): array {
        $type = $definition["type"];
        $rules = [$definition["required"] ? "required" : "nullable"];
        if(!isset($definition["allowedValues"])) $rules[] = $type === "number" ? "numeric" : $type;
        foreach(["maxLength" => "max", "maxItems" => "max", "min" => "min", "max" => "max", "minDate" => "after_or_equal"] as $key => $rule) {
            if(isset($definition[$key])) $rules[] = $rule.":".$definition[$key];
        }
        if(isset($definition["allowedValues"])) $rules[] = "in:".implode(",", $definition["allowedValues"]);
        if($type === "number") $rules[] = Numbers::decimalRule();
        return $rules;
    }

    public static function messages(array $fields): array {
        $messages = [];
        $keys = ["required" => "required", "maxLength" => "max", "min" => "min", "max" => "max",
            "maxItems" => "max", "date" => "date", "minDate" => "after_or_equal", "allowedValues" => "in", "regex" => "regex"];
        foreach($fields as $field => $definition) {
            foreach($keys as $key => $rule) {
                if(isset($definition["messages"][$key])) $messages[$field.".".$rule] = $definition["messages"][$key];
            }
        }
        return $messages;
    }

    private static function field(string $type, bool $required, string $requiredMessage = "Completa este dato."): array {
        return ["type" => $type, "required" => $required, "nullable" => !$required,
            "messages" => ["required" => $requiredMessage, "type" => "Ingresa un valor válido.", "allowedValues" => "Selecciona una opción válida."]];
    }

    private static function text(bool $required, int $maximum, string $requiredMessage = "Completa este dato."): array {
        $definition = self::field("string", $required, $requiredMessage);
        $definition["messages"]["maxLength"] = "Usa :max caracteres o menos.";
        return [...$definition, "maxLength" => $maximum, "lengthUnit" => "codePoint"];
    }

    private static function number(string $type, bool $required, int|float|string $min, int|string $max): array {
        return ["type" => $type, "required" => $required, "nullable" => !$required, "min" => $min, "max" => $max,
            "messages" => ["required" => "Completa este dato.", "type" => $type === "integer" ? "Ingresa un número entero válido." : "Ingresa un número válido.",
                "min" => "Ingresa :min o más.", "max" => "Ingresa :max o menos."]];
    }
}
