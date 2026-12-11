<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Validation;

use App\Models\System\Organizations\{Branch};

final class AdministrationFormLimits {

    private const COMPANY_SOCIAL_LINK = ["maxLength" => 2048, "format" => "url", "messages" => ["url" => "Ingresa un enlace válido que empiece con https:// o http://."]];

    public const RESTAURANT_AREA_STATUSES = ["active", "inactive"];

    public const FORMS = [
        "branches" => [
            "internal_code" => ["maxLength" => 50, "required" => true, "messages" => ["required" => "Ingresa el código interno de la sucursal."]],
            "name" => ["maxLength" => 50, "required" => true, "messages" => ["required" => "Ingresa el nombre de la sucursal."]],
            "address" => ["maxLength" => 100],
            "reference" => ["maxLength" => 100],
            "telephone" => ["maxLength" => 15],
            "email" => ["maxLength" => 100, "format" => "email"],
            "capacity" => ["type" => "integer", "min" => 0, "max" => 2_147_483_647],
            "map_url" => ["maxLength" => 500, "format" => "url"],
            "status" => ["allowedValues" => Branch::STATUSES, "required" => true, "messages" => ["required" => "Selecciona el estado de la sucursal."]],
        ],
        "branchDirectoryFilters" => ["word" => ["maxLength" => 255]],
        "branchCashRegisters" => [
            "code" => ["maxLength" => 30],
            "name" => ["maxLength" => 100, "required" => true, "messages" => ["required" => 'Ingresa el nombre de la caja.']],
        ],
        "branchRestaurantFloors" => [
            "code" => ["maxLength" => 50, "required" => true],
            "name" => ["maxLength" => 150, "required" => true],
            "level_number" => ["type" => 'integer', "min" => -20, "max" => 200, "required" => true],
            "sort_order" => ["type" => 'integer', "min" => 1, "max" => 999],
            "description" => ["maxLength" => 500],
        ],
        "branchRestaurantAreas" => [
            "service_floor_id" => ["type" => "integer", "min" => 1, "required" => true, "messages" => ["required" => "Selecciona el piso del área."]],
            "code" => ["maxLength" => 50, "required" => true, "messages" => ["required" => "Ingresa el código del área."]],
            "name" => ["maxLength" => 150, "required" => true, "messages" => ["required" => "Ingresa el nombre del área."]],
            "sort_order" => ["type" => "integer", "min" => 1, "max" => 999],
            "description" => ["maxLength" => 500],
            "status" => ["allowedValues" => self::RESTAURANT_AREA_STATUSES],
        ],
        "branchRestaurantTables" => [
            "service_floor_id" => ["type" => 'integer', "min" => 1],
            "service_floor_area_id" => ["type" => "integer", "min" => 1],
            "code" => ["maxLength" => 50, "required" => true],
            "name" => ["maxLength" => 150, "required" => true],
            "station_type" => ["maxLength" => 30, "required" => true],
            "capacity" => ["type" => 'integer', "min" => 1, "max" => 999, "required" => true],
            "position_x" => ["type" => 'number', "min" => 0, "max" => 100],
            "position_y" => ["type" => 'number', "min" => 0, "max" => 100],
            "material" => ["maxLength" => 20],
            "description" => ["maxLength" => 500],
        ],
        "roleDirectoryFilters" => [
            "word" => ["maxLength" => 80, "nullable" => true],
        ],
        "roles" => [
            "name" => ["maxLength" => 80, "required" => true, "messages" => ["required" => 'Campo obligatorio.']],
            "permissions.*.actions" => ["type" => 'array', "minItems" => 1, "required" => true, "messages" => ["required" => 'Selecciona al menos una acción.', "minItems" => 'Selecciona al menos una acción.']],
            "branch_ids" => ["type" => 'array', "minItems" => 1, "messages" => ["minItems" => 'Selecciona al menos una sucursal.']],
            "cash_register_ids" => ["type" => 'array', "minItems" => 1, "messages" => ["minItems" => 'Selecciona al menos una caja.']],
            "warehouse_ids" => ["type" => 'array', "minItems" => 1, "messages" => ["minItems" => 'Selecciona al menos un almacén.']],
        ],
        "users" => [
            "name" => ["maxLength" => 100, "required" => true],
            "email" => ["maxLength" => 100, "required" => true],
            "phone_number" => ["maxLength" => 15],
        ],
        "userCreation" => [
            "password" => ["maxLength" => 20, "required" => true],
        ],
        "userPassword" => [
            "password" => ["minLength" => 8, "required" => true, "regex" => '^(?=[\\s\\S]*\\p{L})(?=[\\s\\S]*\\p{N})[\\s\\S]+$', "messages" => ["regex" => 'Incluye al menos una letra y un número.']],
        ],
        "company" => [
            "legal_name" => ["maxLength" => 100, "required" => true],
            "commercial_name" => ["maxLength" => 100, "required" => true],
            "tagline" => ["maxLength" => 200],
            "description" => ["maxLength" => 200],
            "address" => ["maxLength" => 100],
            "telephone" => ["maxLength" => 15],
            "email" => ["maxLength" => 100, "format" => "email"],
            "facebook" => self::COMPANY_SOCIAL_LINK,
            "instagram" => self::COMPANY_SOCIAL_LINK,
            "whatsapp" => self::COMPANY_SOCIAL_LINK,
        ],
        "bookComplaintCreate" => [
            "admin_response" => ["maxLength" => 600, "required" => true],
        ],
        "bookComplaintResponse" => [
            "admin_response" => ["maxLength" => 2000],
            "public_response" => ["maxLength" => 2000],
            "status_note" => ["maxLength" => 500],
        ],
        "staffCheckIn" => [
            "source_reference" => ["maxLength" => 100],
            "observation" => ["maxLength" => 500],
        ],
        "staffBreak" => [
            "reason" => ["maxLength" => 500],
        ],
        "staffCorrection" => [
            "reason" => ["maxLength" => 500, "required" => true],
        ],
        "staffCorrectionReview" => [
            "note" => ["maxLength" => 500],
        ],
        "staffFingerprint" => [
            "device_user_id" => ["type" => 'integer', "min" => 1],
            "finger_index" => ["type" => 'integer', "min" => 0, "max" => 9],
        ],
        "assets" => [
            "internal_code" => ["maxLength" => 50, "required" => true],
            "patrimonial_code" => ["maxLength" => 100],
            "serial_number" => ["maxLength" => 150],
            "name" => ["maxLength" => 50, "required" => true],
            "description" => ["maxLength" => 500],
        ],
        "assetCategories" => [
            "name" => ["maxLength" => 150, "required" => true],
            "description" => ["maxLength" => 500],
        ],
        "assetAssignment" => [
            "quantity" => ["type" => 'number', "min" => 0, "required" => true],
            "acquisition_value" => ["type" => 'number', "min" => 0],
            "note" => ["maxLength" => 500],
        ],
        "biometricDevices" => [
            "model" => ["maxLength" => 255],
            "brand" => ["maxLength" => 255],
            "name" => ["maxLength" => 50, "required" => true],
            "description" => ["maxLength" => 100],
            "serial_number" => ["maxLength" => 50],
            "port" => ["type" => 'integer', "min" => 1, "max" => 65535],
            "device_id" => ["maxLength" => 50],
        ],
        "masterIdentityDocuments" => [
            "code" => ["maxLength" => 50, "required" => true],
            "name" => ["maxLength" => 100, "required" => true],
            "min_length" => ["type" => 'integer', "min" => 1, "max" => 100, "required" => true],
            "max_length" => ["type" => 'integer', "max" => 100, "required" => true],
        ],
        "masterCurrencies" => [
            "code" => ["maxLength" => 10, "required" => true],
            "sign" => ["maxLength" => 10, "required" => true],
            "singular_name" => ["maxLength" => 50, "required" => true],
            "plural_name" => ["maxLength" => 50, "required" => true],
        ],
        "masterTaxes" => [
            "code" => ["maxLength" => 30, "required" => true],
            "name" => ["maxLength" => 255, "required" => true],
            "description" => ["maxLength" => 500],
            "rate" => ["type" => 'number', "min" => 0, "required" => true],
            "min_apply_quantity" => ["type" => 'integer', "min" => 0],
        ],
        "masterPaymentMethods" => [
            "code" => ["maxLength" => 30, "required" => true],
            "name" => ["maxLength" => 255, "required" => true],
            "sunat_code" => ["maxLength" => 10],
        ],
        "masterCompanySettings" => [
            "group" => ["maxLength" => 255, "required" => true],
            "key" => ["maxLength" => 255, "required" => true],
            "description" => ["maxLength" => 500],
        ],
        "masterDocumentTypes" => [
            "code" => ["maxLength" => 50, "required" => true],
            "name" => ["maxLength" => 100, "required" => true],
        ],
    ];

}
