<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Models\System\General\{IdentityDocumentType};
use App\Rules\System\Defaults\{DocumentNumberLength, ExistsInTenant, UniqueInTenant};
use Closure;

final class CustomerValidationRules {

    public static function forDocumentType(int $identityTypeId, ?int $customerId = null): array {

        return self::fields(
            [new ExistsInTenant("identity_document_types", ["status" => "active"], "Selecciona un tipo de documento disponible.")],
            [new DocumentNumberLength($identityTypeId, "número de documento"), new UniqueInTenant("customers", "document_number", $customerId, ["identity_document_type_id" => $identityTypeId], "número de documento")]
        );

    }

    /** Import constraints come only from masters read in the active tenant transaction. */
    public static function forImport(?IdentityDocumentType $type, Closure $uniqueDocument, ?array $birthdatePolicy = null): array {

        return self::fields(
            [function(string $attribute, mixed $value, Closure $fail) use ($type): void {

                if($type === null || $type->status !== "active" || (int) $type->id !== (int) $value) $fail("El tipo de documento no pertenece a la empresa.");

            }],
            [$type === null ? new DocumentNumberLength(0) : DocumentNumberLength::forPreloadedType($type), $uniqueDocument],
            $birthdatePolicy
        );

    }

    private static function fields(array $documentTypeRules, array $documentNumberRules, ?array $birthdatePolicy = null): array {

        $rules = CustomerValidationDefinition::rules($birthdatePolicy);
        $rules["identity_document_type_id"] = [...$rules["identity_document_type_id"], ...$documentTypeRules];
        $rules["document_number"] = [...$rules["document_number"], ...$documentNumberRules];

        return $rules;

    }

}
