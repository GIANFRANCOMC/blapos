<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Validation;

use LogicException;

/** Explicit UI limits shared by System FormRequests and the authenticated editor. */
final class SystemFormLimits {

    private const FORMS = EssentialsFormLimits::FORMS + AdministrationFormLimits::FORMS + TransactionFormLimits::FORMS + OperationsFormLimits::FORMS;

    private const RULE_NAMES = [
        "maxLength" => "max",
        "minLength" => "min",
        "exactLength" => "size",
        "maxItems" => "max",
        "minItems" => "min",
        "min" => "min",
        "max" => "max",
        "between" => "between",
        "decimal" => "decimal",
        "after" => "after",
        "afterOrEqual" => "after_or_equal",
    ];

    private const COPY = [
        "required" => "Completa este dato.",
        "requiredWith" => "Completa este dato.",
        "type" => "Ingresa un valor válido.",
        "maxLength" => "Usa :max caracteres o menos.",
        "minLength" => "Ingresa al menos :min caracteres.",
        "exactLength" => "Ingresa :length caracteres.",
        "min" => "Ingresa un valor de :min o más.",
        "max" => "Ingresa un valor de :max o menos.",
        "maxItems" => "Selecciona :max opciones o menos.",
        "minItems" => "Selecciona al menos :min opciones.",
        "between" => "Ingresa un valor entre :min y :max.",
        "email" => "Ingresa un correo válido, por ejemplo nombre@ejemplo.com.",
        "url" => "Ingresa una URL válida.",
        "digits" => "Ingresa solo dígitos.",
        "date" => "Ingresa una fecha válida.",
    ];

    private const PUBLIC_PROPERTIES = [
        "type", "required", "nullable", "lengthUnit", "maxLength", "minLength", "exactLength", "maxItems", "minItems", "min", "max",
        "format", "regex", "requiredWith", "allowedValues", "lengthSource", "sameAs", "minDate", "maxDate", "dateTime", "after", "afterOrEqual", "maxSpanDays",
        "trim", "showCharCounter",
    ];

    private static function copy(array $field, string $bound): ?string {

        return $field["messages"][$bound] ?? self::COPY[$bound] ?? null;

    }

    public static function bound(string $form, string $field, string $bound = "maxLength"): int|float|string {

        return self::FORMS[$form][$field][$bound]
            ?? throw new LogicException("Undefined System form bound: {$form}.{$field}.{$bound}");

    }

    public static function rule(string $form, string $field, string $bound = "maxLength"): string {

        if($bound === "between") return "between:".self::bound($form, $field, "min").",".self::bound($form, $field, "max");

        return self::RULE_NAMES[$bound].":".self::bound($form, $field, $bound);

    }

    public static function messages(string $form): array {

        $messages = [];

        foreach(self::FORMS[$form] ?? [] as $name => $field) {
            foreach(self::RULE_NAMES + ["required" => "required", "requiredWith" => "required_with", "email" => "email", "url" => "url", "regex" => "regex",
                "date" => "date"] as $bound => $rule) {
                $active = isset($field[$bound]) || ($field["format"] ?? null) === $bound;
                if($bound === "between") $active = isset($field["min"], $field["max"]);
                if($bound === "required") $active = ($field["required"] ?? null) === true;
                if($bound === "date") $active = ($field["type"] ?? null) === "date";
                if(!$active || !is_string($text = self::copy($field, $bound))) continue;

                if($bound === "exactLength") $text = str_replace(":length", ":size", $text);
                $messages[$name.".".$rule] = $text;
            }
        }

        return $messages;

    }

    private static function projectFields(array $definition): array {

        $fields = [];
        foreach($definition as $name => $field) {
            $public = array_intersect_key($field, array_fill_keys(self::PUBLIC_PROPERTIES, true)) + ["type" => "string"];
            if($public["type"] === "string") $public["lengthUnit"] ??= "codePoint";
            if(isset($public["exactLength"])) {
                $public["minLength"] = $public["maxLength"] = $public["exactLength"];
            }
            $public["reflectRequired"] = array_key_exists("required", $field);
            $public["required"] ??= false;
            $public["nullable"] ??= !$public["required"];

            $copy = [];
            foreach(array_keys(self::COPY) as $key) {
                if(!isset($field[$key]) && !isset($field["messages"][$key]) && ($field["format"] ?? null) !== $key && $key !== "type") continue;
                $copy[$key] = self::copy($field, $key);
            }
            if(isset($field["min"], $field["max"]) && ($field["useBetween"] ?? false)) {
                $copy["min"] = $copy["max"] = self::copy($field, "between");
            }
            $public["messages"] = $field["messages"] ?? [];
            $public["messages"] += $copy;
            $fields[$name] = $public;
        }

        return ["version" => 1, "fields" => $fields];

    }

    public static function forClient(?string $form = null): array {

        $definitions = self::FORMS;
        if($form !== null) return self::projectFields($definitions[$form] ?? []);

        return array_map(self::projectFields(...), $definitions);

    }

}
