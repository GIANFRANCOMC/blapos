<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Validation;

final class TransactionFormLimits {

    public const FORMS = [
        "supplier" => [
            "document_type" => ["maxLength" => 20, "nullable" => true],
            "document_number" => ["maxLength" => 30, "nullable" => true],
            "name" => ["maxLength" => 255, "required" => true],
            "contact_name" => ["maxLength" => 255, "nullable" => true],
            "telephone" => ["maxLength" => 30, "nullable" => true],
            "email" => ["maxLength" => 255, "nullable" => true, "format" => "email"],
            "address" => ["maxLength" => 255, "nullable" => true],
            "payment_term_days" => ["type" => "integer", "min" => 0, "max" => 3650, "nullable" => true],
            "contacts" => ["type" => "array", "maxItems" => 20, "nullable" => true],
            "contacts.*.name" => ["maxLength" => 255, "required" => true],
            "contacts.*.position" => ["maxLength" => 100, "nullable" => true],
            "contacts.*.telephone" => ["maxLength" => 30, "nullable" => true],
            "contacts.*.email" => ["maxLength" => 255, "nullable" => true, "format" => "email"],
            "bank_accounts" => ["type" => "array", "maxItems" => 20, "nullable" => true],
            "bank_accounts.*.bank_name" => ["maxLength" => 150, "required" => true],
            "bank_accounts.*.currency_code" => ["maxLength" => 10, "required" => true],
            "bank_accounts.*.account_number" => ["maxLength" => 100, "required" => true],
            "bank_accounts.*.interbank_code" => ["maxLength" => 100, "nullable" => true],
        ],
        "purchase" => [
            "document_series" => ["maxLength" => 20, "nullable" => true],
            "document_number" => ["maxLength" => 50, "nullable" => true],
            "installment_count" => ["type" => "integer", "min" => 1, "max" => 120, "nullable" => true],
            "observation" => ["maxLength" => 1000, "nullable" => true],
            "payments" => ["type" => "array", "maxItems" => 20, "nullable" => true],
            "payments.*.reference" => ["maxLength" => 100, "nullable" => true],
            "payments.*.note" => ["maxLength" => 300, "nullable" => true],
            "items" => ["type" => "array", "maxItems" => 100, "required" => true, "messages" => ["maxItems" => "Puedes agregar hasta :max productos."]],
        ],
        "purchaseReceipt" => [
            "observation" => ["maxLength" => 1000, "nullable" => true],
        ],
        "sale" => [
            "observation" => ["maxLength" => 300, "nullable" => true],
            "delivery_observation" => ["maxLength" => 500, "nullable" => true],
            "installment_count" => ["type" => "integer", "min" => 1, "max" => 120, "nullable" => true],
            "payments" => ["type" => "array", "maxItems" => 20, "nullable" => true],
            "payments.*.reference" => ["maxLength" => 100, "nullable" => true],
            "payments.*.note" => ["maxLength" => 300, "nullable" => true],
            "details.*.observation" => ["maxLength" => 300, "nullable" => true],
            "details.*.extras.observation" => ["maxLength" => 300, "nullable" => true],
        ],
        "saleDelivery" => [
            "observation" => ["maxLength" => 500, "nullable" => true],
            "items" => ["type" => "array", "maxItems" => 100, "required" => true],
        ],
        "saleRefund" => [
            "reason" => ["maxLength" => 500, "required" => true, "messages" => ["required" => "Indica por qué se devuelve el dinero."]],
            "payment_references.*.reference" => ["maxLength" => 100, "nullable" => true],
        ],
        "quotation" => [
            "observation" => ["maxLength" => 2000, "nullable" => true],
            "details" => ["type" => "array", "maxItems" => 100, "required" => true],
            "details.*.observation" => ["maxLength" => 1000, "nullable" => true],
        ],
        "inventoryOperation" => [
            "reason" => ["maxLength" => 100, "required" => true],
            "items" => ["type" => "array", "maxItems" => 100, "required" => true, "messages" => ["maxItems" => "Puedes agregar hasta :max productos."]],
        ],
        "inventoryStock" => [
            "reason" => ["maxLength" => 100, "nullable" => true],
        ],
        "inventoryTransfer" => [
            "reason" => ["maxLength" => 255, "required" => true],
            "items" => ["type" => "array", "maxItems" => 100, "required" => true, "messages" => ["maxItems" => "Puedes agregar hasta :max productos."]],
        ],
        "inventoryTransferOperation" => [
            "kind" => ["nullable" => true],
            "reason" => ["maxLength" => 255, "nullable" => true, "requiredWith" => ["kind"]],
            "items" => ["type" => "array", "maxItems" => 100, "required" => true],
        ],
        "inventoryTransferCancellation" => [
            "cancellation_reason" => ["maxLength" => 255, "nullable" => true],
        ],
        "inventoryTransferFilters" => [
            "product_search" => ["maxLength" => 255, "nullable" => true],
            "reference" => ["maxLength" => 40, "nullable" => true],
        ],
        "inventoryStockAlertFilters" => [
            "product_search" => ["maxLength" => 100, "nullable" => true],
        ],
    ];

}
