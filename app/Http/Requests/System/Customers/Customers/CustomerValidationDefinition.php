<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Models\System\Customers\{Customer};
use App\Services\System\Customers\Customers\{CustomerBirthdatePolicy};

/** Shared basic constraints; database rules and authorization never enter the public contract. */
final class CustomerValidationDefinition {

    private static function fields(): array {

        return [
            "identity_document_type_id" => ["required" => true, "nullable" => false, "type" => "integer"],
            "document_number" => ["required" => true, "nullable" => false, "type" => "string", "format" => "digits", "lengthSource" => "identityDocumentType"],
            "name" => ["required" => true, "nullable" => false, "type" => "string", "maxLength" => 100],
            "email" => ["required" => false, "nullable" => true, "type" => "string", "format" => "email", "maxLength" => 100],
            "phone_number" => ["required" => false, "nullable" => true, "type" => "string", "maxLength" => 15],
            "emergency_contact_name" => ["required" => false, "nullable" => true, "type" => "string", "maxLength" => 255, "requiredWith" => ["emergency_contact_phone"]],
            "emergency_contact_phone" => ["required" => false, "nullable" => true, "type" => "string", "maxLength" => 50, "requiredWith" => ["emergency_contact_name"]],
            "medical_notes" => ["required" => false, "nullable" => true, "type" => "string", "maxLength" => 5000],
            "gender" => ["required" => false, "nullable" => true, "type" => "string", "allowedValues" => array_column(Customer::getGenders(), "code")],
            "birthdate" => ["required" => false, "nullable" => true, "type" => "date", "format" => "date"],
            "status" => ["required" => true, "nullable" => false, "type" => "string", "allowedValues" => array_column(Customer::getStatuses(), "code")],
        ];

    }

    /** Laravel constraints shared by create, update and import; no client metadata is executed. */
    public static function rules(?array $birthdatePolicy = null): array {

        $rules = [];
        foreach(self::fields() as $field => $definition) {

            $fieldRules = [];
            if($definition["required"]) $fieldRules[] = "required";
            if($definition["nullable"]) $fieldRules[] = "nullable";
            if($definition["type"] === "date") {

                $dateRules = array_filter(CustomerBirthdatePolicy::rules($birthdatePolicy), static fn($rule) => !is_string($rule) || !in_array($rule, ["required", "nullable"], true));
                $rules[$field] = [...$fieldRules, ...$dateRules];

                continue;

            }

            if($definition["type"] === "integer") $fieldRules[] = "integer";
            // Email and allowed string values retain their existing Laravel
            // type/error behavior rather than adding a new leading string rule.
            if($definition["type"] === "string" && ($definition["format"] ?? null) !== "email" && !isset($definition["allowedValues"])) $fieldRules[] = "string";
            if(($definition["format"] ?? null) === "email") $fieldRules[] = "email";
            if(isset($definition["maxLength"])) $fieldRules[] = "max:".$definition["maxLength"];
            if(isset($definition["allowedValues"])) $fieldRules[] = "in:".implode(",", $definition["allowedValues"]);
            if(isset($definition["requiredWith"])) $fieldRules[] = "required_with:".implode(",", $definition["requiredWith"]);
            $rules[$field] = $fieldRules;

        }

        return $rules;

    }

    /** Only this allowlist can be serialized, never rule objects, SQL or tenant queries. */
    public static function forClient(array $birthdatePolicy): array {

        $fields = [];
        $allowlist = array_flip(["required", "nullable", "type", "format", "maxLength", "allowedValues", "requiredWith", "lengthSource"]);
        foreach(self::fields() as $field => $definition) {

            $public = array_intersect_key($definition, $allowlist);
            if($definition["type"] === "string") $public["lengthUnit"] = "codePoint";
            if($definition["type"] === "date") $public["maxDate"] = $birthdatePolicy["maxDate"];
            $public["messages"] = CustomerValidationMessages::forClient($field, $definition);
            $fields[$field] = $public;

        }

        return ["version" => 1, "fields" => $fields];

    }

}
