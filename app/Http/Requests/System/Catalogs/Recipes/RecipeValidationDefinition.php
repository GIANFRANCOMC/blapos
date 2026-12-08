<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\Recipes;

use App\Helpers\System\{Numbers};

final class RecipeValidationDefinition {

    private static function definitions(): array {
        $quantity = ["type" => "number", "positive" => true, "min" => Numbers::decimalStep(), "max" => Numbers::maxValue()];
        $percentage = ["type" => "number", "min" => 0, "max" => 100];
        $active = ["type" => "string", "allowedValues" => ["active", "inactive"]];

        $fields = [
            "item_id" => ["type" => "integer", "required" => true],
            "yield_quantity" => $quantity + ["required" => true],
            "waste_percentage" => $percentage,
            "preparation_notes" => ["type" => "string", "maxLength" => 1000],
            "status" => $active + ["required" => true],
            "components" => ["type" => "array", "maxItems" => 200],
            "toppings" => ["type" => "array", "maxItems" => 100],
            "toppings.*.name" => ["type" => "string", "maxLength" => 100],
            "toppings.*.description" => ["type" => "string", "maxLength" => 255],
            "toppings.*.price" => ["type" => "number", "min" => 0, "max" => $quantity["max"]],
            "toppings.*.currency_id" => ["type" => "integer"],
            "toppings.*.item_id" => ["type" => "integer"],
            "toppings.*.max_quantity" => ["type" => "integer", "min" => 1],
            "toppings.*.status" => $active,
            "toppings.*.components" => ["type" => "array", "maxItems" => 100],
            "options" => ["type" => "array", "maxItems" => 100],
            "options.*.name" => ["type" => "string", "maxLength" => 100],
            "options.*.description" => ["type" => "string", "maxLength" => 255],
            "options.*.max_portions" => ["type" => "integer", "min" => 1],
            "options.*.status" => $active,
            "options.*.components" => ["type" => "array", "maxItems" => 100],
        ];
        foreach(["components.*", "toppings.*.components.*", "options.*.components.*"] as $path) {
            $fields[$path.".item_id"] = ["type" => "integer", "requiredWith" => [$path.".quantity"]];
            $fields[$path.".quantity"] = $quantity + ["requiredWith" => [$path.".item_id"]];
            $fields[$path.".waste_percentage"] = $percentage;
            $fields[$path.".note"] = ["type" => "string", "maxLength" => 255];
        }
        return $fields;
    }

    private static function copy(array $field): array {
        return [
            "required" => "Campo obligatorio.",
            "requiredWith" => "Campo obligatorio.",
            "type" => match($field["type"]) {
                "number" => "Ingresa un número válido.",
                "integer" => "Ingresa un número entero válido.",
                "array" => "Selecciona una opción válida.",
                default => "Ingresa un texto válido.",
            },
            "allowedValues" => "Selecciona una opción válida.",
            "maxItems" => "Agrega como máximo :max registros.",
            "maxLength" => "Debe tener como máximo :max caracteres.",
            "min" => ($field["positive"] ?? false) ? "Debe ser mayor que cero." : "El valor mínimo permitido es :min.",
            "max" => "El valor máximo permitido es :max.",
        ];
    }

    public static function forClient(): array {
        $fields = [];
        foreach(self::definitions() as $key => $field) {
            $messages = self::copy($field);
            unset($field["positive"]);
            foreach(["min", "max"] as $bound) {
                if(isset($field[$bound]) && is_string($field[$bound])) $field[$bound] = (float) $field[$bound];
            }
            $required = $field["required"] ?? false;
            $fields[$key] = $field + ["required" => $required, "nullable" => !$required, "messages" => $messages];
            if(isset($field["maxLength"])) $fields[$key]["lengthUnit"] = "codePoint";
        }
        return ["version" => 1, "fields" => $fields];
    }

    public static function rules(): array {
        $rules = [];
        foreach(self::definitions() as $key => $field) {
            $fieldRules = [($field["required"] ?? false) ? "required" : "nullable"];
            if(isset($field["requiredWith"])) $fieldRules[] = "required_with:".implode(",", $field["requiredWith"]);
            if(isset($field["allowedValues"])) $fieldRules[] = "in:".implode(",", $field["allowedValues"]);
            else $fieldRules[] = $field["type"] === "number" ? "numeric" : $field["type"];
            if($field["positive"] ?? false) $fieldRules[] = "gt:0";
            elseif(isset($field["min"])) $fieldRules[] = "min:".$field["min"];
            $max = $field["maxLength"] ?? $field["maxItems"] ?? $field["max"] ?? null;
            if($max !== null) $fieldRules[] = "max:".$max;
            if($field["type"] === "number") $fieldRules[] = Numbers::decimalRule();
            $rules[$key] = $fieldRules;
        }
        return $rules;
    }

    public static function messages(): array {
        $messages = [];
        foreach(self::definitions() as $key => $field) {
            $copy = self::copy($field);
            if(isset($field["maxLength"])) $messages["{$key}.max"] = $copy["maxLength"];
            if(isset($field["maxItems"])) $messages["{$key}.max"] = $copy["maxItems"];
            if(isset($field["min"])) $messages[$key.(($field["positive"] ?? false) ? ".gt" : ".min")] = $copy["min"];
            if(isset($field["max"])) $messages["{$key}.max"] = $copy["max"];
        }
        return $messages;
    }
}
