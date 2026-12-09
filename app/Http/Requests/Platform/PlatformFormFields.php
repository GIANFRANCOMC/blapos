<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Enums\System\Tenancy\TenantStatus;
use App\Services\System\Tenancy\TenantAdministrationService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class PlatformFormFields {

    public const LOGIN = "login";
    public const PROFILE = "profile";
    public const PROVISION = "provision";
    public const TENANT_FILTERS = "tenantFilters";
    public const TENANT_STATUS = "tenantStatus";
    public const MODULES = "modules";
    public const ANNOUNCEMENT = "announcement";
    public const ANNOUNCEMENT_STATUS = "announcementStatus";
    public const HTTP_FILTERS = "httpFilters";
    public const TENANT_OPTIONS = "tenantOptions";

    private const SLUG = '^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$';
    private const DOCUMENT = '^[A-Za-z0-9-]+$';
    private const ROBUST_PASSWORD = '(?=[\s\S]*\p{Ll})(?=[\s\S]*\p{Lu})(?=[\s\S]*\p{N})(?=[\s\S]*[\p{Z}\p{S}\p{P}])';
    private const PASSWORD_MIN = 12;
    private const PASSWORD_MAX = 255;
    private const EMAIL_MAX = 190;
    private const NAME_MAX = 150;
    private const SEARCH_MAX = 100;

    private static function field(string $type, bool $required, array $options = []): array {

        return ["type" => $type, "required" => $required, "nullable" => !$required] + $options;

    }

    private static function text(int $max, bool $required = true, array $options = []): array {

        return self::field("string", $required, ["maxLength" => $max, "lengthUnit" => "codePoint"] + $options);

    }

    private static function password(bool $required, array $options = []): array {

        return self::text(self::PASSWORD_MAX, $required, ["trim" => false, "secret" => true] + $options);

    }

    private static function confirmation(string $field, bool $required): array {

        return self::password($required, [
            "minLength" => self::PASSWORD_MIN, "sameAs" => $field,
            ...($required ? [] : ["requiredWith" => [$field]]), "clientOnly" => true,
        ]);

    }

    private static function options(array $values, bool $required = true): array {

        return self::field("string", $required, ["allowedValues" => $values]);

    }

    private static function fields(string $form): array {

        return match($form) {
            self::LOGIN => [
                "email" => self::text(self::EMAIL_MAX, true, ["format" => "email"]),
                "password" => self::password(true),
            ],
            self::PROFILE => [
                "name" => self::text(self::NAME_MAX),
                "email" => self::text(self::EMAIL_MAX, true, ["format" => "email"]),
                "current_password" => self::password(true),
                "password" => self::password(false, ["minLength" => self::PASSWORD_MIN, "strong" => true]),
                "password_confirmation" => self::confirmation("password", false),
            ],
            self::PROVISION => [
                "slug" => self::text(60, true, ["regex" => self::SLUG]),
                "document_number" => self::text(20, true, ["regex" => self::DOCUMENT]),
                "commercial_name" => self::text(180),
                "legal_name" => self::text(220),
                "admin_name" => self::text(self::NAME_MAX),
                "admin_email" => self::text(self::EMAIL_MAX, true, ["format" => "email"]),
                "admin_password" => self::password(true, ["minLength" => self::PASSWORD_MIN, "strong" => true]),
                "admin_password_confirmation" => self::confirmation("admin_password", true),
            ],
            self::TENANT_FILTERS => [
                "search" => self::text(self::SEARCH_MAX, false),
                "status" => self::options(TenantStatus::values(), false),
                "page" => self::field("integer", false, ["min" => 1]),
                "per_page" => self::field("integer", false, ["min" => TenantAdministrationService::LIST_MIN_PER_PAGE, "max" => TenantAdministrationService::LIST_MAX_PER_PAGE]),
                "sort_direction" => self::options(["asc", "desc"], false),
            ],
            self::TENANT_STATUS => [
                "status" => self::options(TenantStatus::manuallyAssignableValues()),
                "reason" => self::text(1000, false),
            ],
            self::MODULES => ["modules" => self::field("array", false, ["maxItems" => 200])],
            self::ANNOUNCEMENT => [
                "title" => self::text(180),
                "message" => self::text(2000),
                "severity" => self::options(["info", "success", "warning", "danger"]),
                "starts_at" => self::field("date", false),
                "ends_at" => self::field("date", false, ["afterOrEqual" => "starts_at"]),
                "dismissible" => self::field("boolean", false),
            ],
            self::ANNOUNCEMENT_STATUS => ["status" => self::options(["active", "inactive"])],
            self::HTTP_FILTERS => [
                "uuid" => self::field("string", false, ["format" => "uuid", "maxLength" => 36, "lengthUnit" => "utf16"]),
                "code" => self::field("integer", false, ["min" => 400, "max" => 599, "maxLength" => 3]),
                "date_from" => self::field("date", false),
                "date_to" => self::field("date", false, ["afterOrEqual" => "date_from"]),
                "sort_direction" => self::options(["asc", "desc"], false),
            ],
            self::TENANT_OPTIONS => ["q" => self::text(self::SEARCH_MAX, false)],
        };

    }

    public static function rules(string $form, bool $withHttpStart = false): array {

        $rules = [];
        foreach(self::fields($form) as $name => $field) {
            if($field["clientOnly"] ?? false) continue;

            $format = $field["format"] ?? null;
            $type = $format === "email" || $format === "uuid" ? $format : $field["type"];
            if($form === self::HTTP_FILTERS && $type === "date") $type = "date_format:Y-m-d";
            $fieldRules = [$field["required"] ? "required" : "nullable"];
            $fieldRules[] = isset($field["allowedValues"]) ? Rule::in($field["allowedValues"]) : $type;
            if(isset($field["maxLength"]) && $form !== self::HTTP_FILTERS) $fieldRules[] = "max:".$field["maxLength"];
            if(isset($field["min"], $field["max"])) $fieldRules[] = "between:".$field["min"].",".$field["max"];
            elseif(isset($field["min"])) $fieldRules[] = "min:".$field["min"];
            if(isset($field["maxItems"])) $fieldRules[] = "max:".$field["maxItems"];
            if(isset($field["regex"])) $fieldRules[] = "regex:~".$field["regex"]."~";
            if(isset($field["afterOrEqual"]) && ($form !== self::HTTP_FILTERS || $withHttpStart)) $fieldRules[] = "after_or_equal:".$field["afterOrEqual"];
            if($field["strong"] ?? false) {
                $fieldRules[] = "confirmed";
                $fieldRules[] = Password::min($field["minLength"])->mixedCase()->numbers()->symbols();
            }

            $rules[$name] = $fieldRules;
        }
        if($form === self::MODULES) $rules["modules.*"] = ["integer", "distinct"];

        return $rules;

    }

    private static function copy(string $name, array $field): array {

        $copy = [
            "required" => isset($field["allowedValues"]) ? "Selecciona una opción." : "Completa este dato.",
            "type" => match($field["type"]) {
                "integer", "number" => "Ingresa un número válido.",
                "array" => "Selecciona los módulos válidos.",
                "boolean" => "Selecciona una opción válida.",
                default => "Ingresa un dato válido.",
            },
            "email" => "Ingresa un correo válido, por ejemplo nombre@ejemplo.com.",
            "uuid" => "Ingresa una referencia UUID válida.",
            "date" => "Ingresa una fecha válida.",
            "allowedValues" => "Selecciona una opción válida.",
            "maxLength" => "Usa :max caracteres o menos.",
            "minLength" => "Ingresa al menos :min caracteres.",
            "maxItems" => "Selecciona :max módulos o menos.",
            "min" => isset($field["max"]) ? "Ingresa un valor entre :min y :max." : "Ingresa :min o más.",
            "max" => isset($field["min"]) ? "Ingresa un valor entre :min y :max." : "Ingresa :max o menos.",
            "sameAs" => "Las contraseñas deben coincidir.",
            "afterOrEqual" => "La fecha final debe ser igual o posterior a la inicial.",
        ];
        if($name === "slug") $copy["regex"] = "Usa letras minúsculas, números y guiones entre caracteres.";
        if($name === "document_number") $copy["regex"] = "Usa letras, números o guiones.";
        if($name === "code") {
            $copy["type"] = "Ingresa un código HTTP válido.";
            $copy["min"] = $copy["max"] = "El código debe estar entre :min y :max.";
        }
        if($name === "sort_direction") $copy["allowedValues"] = "Selecciona un orden válido para la fecha.";
        if($field["strong"] ?? false) $copy["regex"] = "Incluye mayúsculas, minúsculas, números y símbolos.";

        return $copy;

    }

    public static function messages(string $form): array {

        $messages = [];
        foreach(self::fields($form) as $name => $field) {
            if($field["clientOnly"] ?? false) continue;
            $copy = self::copy($name, $field);
            foreach(["required" => "required", "string" => "type", "integer" => "type", "array" => "type", "boolean" => "type", "email" => "email",
                "uuid" => "uuid", "date" => "date", "date_format" => "date", "in" => "allowedValues", "max" => isset($field["maxItems"]) ? "maxItems" : "maxLength",
                "min" => "min", "between" => "min", "after_or_equal" => "afterOrEqual", "confirmed" => "sameAs"] as $rule => $key) {
                $messages[$name.".".$rule] = $copy[$key];
            }
            if(isset($copy["regex"])) $messages[$name.".regex"] = $copy["regex"];
            if($field["strong"] ?? false) {
                $messages[$name.".min"] = $copy["minLength"];
                foreach(["mixed", "numbers", "symbols"] as $rule) $messages[$name.".password.".$rule] = $copy["regex"];
            }
        }
        if($form === self::MODULES) {
            $messages["modules.*.integer"] = "Selecciona los módulos válidos.";
            $messages["modules.*.distinct"] = "Selecciona cada módulo una sola vez.";
        }

        return $messages;

    }

    public static function forClient(string $form): array {

        $fields = self::fields($form);
        foreach($fields as $name => &$field) {
            $field["messages"] = self::copy($name, $field);
            if($field["strong"] ?? false) $field["regex"] = self::ROBUST_PASSWORD;
            if($field["secret"] ?? false) $field["showCharCounter"] = false;
            if($name === "admin_password" || $name === "admin_password_confirmation") unset($field["trim"]);
            unset($field["strong"], $field["secret"], $field["clientOnly"]);
        }

        return ["version" => 1, "fields" => $fields];

    }

    public static function forShell(): array {

        $forms = [self::PROFILE, self::PROVISION, self::TENANT_FILTERS, self::TENANT_STATUS, self::MODULES, self::ANNOUNCEMENT, self::ANNOUNCEMENT_STATUS, self::HTTP_FILTERS, self::TENANT_OPTIONS];

        return array_combine($forms, array_map(self::forClient(...), $forms));

    }

}
