<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Subscriptions;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Catalogs\Offerings\{OfferingValidation};
use App\Rules\System\Catalogs\{DelimitedArrayTextLength};

final class SubscriptionValidationDefinition {

    public const CODE_LIMIT = 50;
    public const NAME_LIMIT = 100;
    public const DESCRIPTION_LIMIT = 100;

    private static function fields(mixed $minimum = null, mixed $maximum = null): array {
        ["minimumBound" => $minimumBound, "saleMinimum" => $saleMinimum, "saleMaximum" => $saleMaximum, "companyMaximum" => $companyMaximum]
            = OfferingValidation::priceBounds($minimum, $maximum);
        return [
            "internal_code" => ["type" => "string", "required" => true, "maxLength" => self::CODE_LIMIT],
            "name" => ["type" => "string", "required" => true, "maxLength" => self::NAME_LIMIT],
            "description" => ["type" => "string", "maxLength" => self::DESCRIPTION_LIMIT],
            "duration_value" => ["type" => "integer", "required" => true, "min" => 1, "max" => $saleMaximum],
            "duration_type" => ["type" => "string", "required" => true, "allowedValues" => ["hour", "day", "today", "month", "year"]],
            "price" => ["type" => "number", "required" => true, "min" => $saleMinimum, "max" => $saleMaximum],
            "min_price" => ["type" => "number", "min" => 0, "max" => $companyMaximum],
            "max_price" => ["type" => "number", "min" => $minimumBound, "max" => $companyMaximum],
            "price_includes_tax" => ["type" => "boolean"],
            "igv_exempt" => ["type" => "boolean"],
            "commission_type" => ["type" => "string", "allowedValues" => ["none", "percentage", "fixed"]],
            "commission_value" => ["type" => "number", "min" => 0, "max" => $companyMaximum],
            "currency_id" => ["type" => "integer", "required" => true],
            "capacity_control_enabled" => ["type" => "boolean"],
            "capacity_limit" => ["type" => "integer", "min" => OfferingValidation::CAPACITY_MIN, "max" => OfferingValidation::CAPACITY_MAX],
            "expires_at" => ["type" => "date"],
            "attendance_limit_per_day" => ["type" => "integer", "min" => 1, "max" => 1000],
            "benefits" => ["type" => "string", "maxLength" => 100, "maxEntries" => 50, "listLabel" => "beneficios"],
            "restrictions" => ["type" => "string", "maxLength" => 100, "maxEntries" => 50, "listLabel" => "restricciones"],
            "status" => ["type" => "string", "required" => true, "allowedValues" => ["active", "inactive"]],
        ];
    }

    private static function copy(string $key, array $field): array {
        return [
            "required" => $key === "capacity_limit" ? OfferingValidation::CAPACITY_REQUIRED : "Campo obligatorio.",
            "type" => match($field["type"]) {
                "number" => "Ingresa un número válido.",
                "integer" => "Ingresa un número entero válido.",
                "boolean" => "Selecciona una opción válida.",
                "date" => "Ingresa una fecha válida.",
                default => "Ingresa un texto válido.",
            },
            "date" => "Ingresa una fecha válida.",
            "allowedValues" => "Selecciona una opción válida.",
            "maxLength" => isset($field["listLabel"])
                ? "El campo {$field["listLabel"]} no puede superar :max caracteres en total."
                : "Debe tener como máximo :max caracteres.",
            "min" => $key === "max_price" ? "El precio máximo debe ser mayor o igual al precio mínimo (:min)." : "El valor mínimo permitido es :min.",
            "max" => "El valor máximo permitido es :max.",
        ];
    }

    public static function forClient(): array {
        $fields = [];
        foreach(self::fields() as $key => $field) {
            $messages = self::copy($key, $field);
            unset($field["maxEntries"], $field["listLabel"]);
            foreach(["min", "max"] as $bound) {
                if(isset($field[$bound]) && is_string($field[$bound])) $field[$bound] = (float) $field[$bound];
            }
            $required = $field["required"] ?? false;
            $fields[$key] = $field + ["required" => $required, "nullable" => !$required, "messages" => $messages];
            if(isset($field["maxLength"])) $fields[$key]["lengthUnit"] = "codePoint";
        }
        return ["version" => 1, "fields" => $fields];
    }

    public static function rules(mixed $minimum, mixed $maximum): array {
        $rules = [];
        foreach(self::fields($minimum, $maximum) as $key => $field) {
            if(isset($field["maxEntries"])) {
                $rules[$key] = ["nullable", "array", "max:".$field["maxEntries"], new DelimitedArrayTextLength($field["maxLength"], $field["listLabel"])];
                $rules[$key.".*"] = ["string", "max:".$field["maxLength"]];
                continue;
            }
            $fieldRules = [($field["required"] ?? false) ? "required" : "nullable"];
            if(isset($field["allowedValues"])) $fieldRules[] = "in:".implode(",", $field["allowedValues"]);
            else $fieldRules[] = $field["type"] === "number" ? "numeric" : $field["type"];
            if(isset($field["min"])) $fieldRules[] = "min:".$field["min"];
            $max = $field["maxLength"] ?? $field["max"] ?? null;
            if($max !== null) $fieldRules[] = "max:".$max;
            if($field["type"] === "number") $fieldRules[] = Numbers::decimalRule();
            $rules[$key] = $fieldRules;
        }
        return $rules;
    }

    public static function messages(): array {
        $messages = [];
        foreach(self::fields() as $key => $field) {
            $copy = self::copy($key, $field);
            if(isset($field["maxLength"]) && !isset($field["maxEntries"])) $messages["{$key}.max"] = $copy["maxLength"];
            if(isset($field["min"])) $messages["{$key}.min"] = $copy["min"];
            if(isset($field["max"])) $messages["{$key}.max"] = $copy["max"];
        }
        return $messages;
    }
}
