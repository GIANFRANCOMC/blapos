<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Catalogs\References;

use App\Services\System\Base\InternalCodeService;

final class CatalogReferenceValidation {

    private const BRAND_CODE_PATTERN = '[A-Za-z0-9._-]+';

    private const BRAND_CODE_MESSAGE = "El código interno solo puede contener letras, números, puntos, guiones y guiones bajos.";

    private static function fields(string $entity): array {
        $brand = $entity === "brand";
        $fields = [
            "internal_code" => ["required" => true, "nullable" => false, "type" => "string", "maxLength" => 50,
                "trim" => false, "regex" => $brand ? "^".self::BRAND_CODE_PATTERN."$" : '^[^\s\p{Z}]+$'],
            "name" => ["required" => true, "nullable" => false, "type" => "string", "maxLength" => $brand ? 100 : 50],
            "description" => ["required" => false, "nullable" => true, "type" => "string", "maxLength" => $brand ? 250 : 100],
            "status" => ["required" => true, "nullable" => false, "type" => "string", "allowedValues" => ["active", "inactive"]],
        ];

        if($brand) $fields["website_url"] = ["required" => false, "nullable" => true, "type" => "string", "format" => "url", "maxLength" => 500];

        return $fields;
    }

    public static function rules(string $entity, bool $forImport = false): array {
        $rules = [];
        foreach(self::fields($entity) as $field => $definition) {
            $fieldRules = [$definition["required"] ? "required" : "nullable"];
            if(isset($definition["allowedValues"])) $fieldRules[] = "in:".implode(",", $definition["allowedValues"]);
            else $fieldRules[] = $definition["format"] ?? $definition["type"];
            if(isset($definition["maxLength"])) $fieldRules[] = "max:".$definition["maxLength"];
            if(isset($definition["regex"])) $fieldRules[] = $entity === "brand" || $forImport
                ? 'regex:/\A'.self::BRAND_CODE_PATTERN.'\z/' : InternalCodeService::WITHOUT_WHITESPACE;
            $rules[$field] = $fieldRules;
        }

        return $rules;
    }

    public static function messages(string $entity, bool $forImport = false): array {
        $messages = [];
        foreach(self::fields($entity) as $field => $definition) {
            foreach(self::fieldMessages($forImport ? "brand" : $entity, $definition) as $rule => $copy) {
                $laravelRule = match ($rule) {
                    "type" => "string",
                    "maxLength" => "max",
                    "allowedValues" => "in",
                    default => $rule,
                };
                $messages[$field.".".$laravelRule] = $copy;
            }
        }

        return $messages;
    }

    public static function forClient(string $entity): array {
        $fields = [];
        foreach(self::fields($entity) as $field => $definition) {
            $fields[$field] = [...$definition, "lengthUnit" => "codePoint", "messages" => self::fieldMessages($entity, $definition)];
        }

        return ["version" => 1, "fields" => $fields];
    }

    public static function forQuickCreate(): array {
        return ["brand" => self::forClient("brand"), "category" => self::forClient("category")];
    }

    private static function fieldMessages(string $entity, array $definition): array {
        $messages = ["required" => "Campo obligatorio.", "type" => "Ingresa un texto válido."];
        if(isset($definition["maxLength"])) $messages["maxLength"] = "Debe tener como máximo :max caracteres.";
        if(isset($definition["allowedValues"])) $messages["allowedValues"] = "Selecciona una opción válida.";
        if(isset($definition["regex"])) $messages["regex"] = $entity === "brand" ? self::BRAND_CODE_MESSAGE : "El código interno debe escribirse sin espacios.";
        if(($definition["format"] ?? null) === "url") $messages["url"] = "Ingresa una URL válida.";

        return $messages;
    }
}
