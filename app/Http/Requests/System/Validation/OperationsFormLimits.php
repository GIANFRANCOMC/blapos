<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Validation;

use App\Helpers\System\{Numbers};

final class OperationsFormLimits {

    private const REFERENCE = ["maxLength" => 100];
    private const SHORT_NOTE = ["maxLength" => 300];
    private const NOTE = ["maxLength" => 500];
    private const EXPENSE_NOTE = ["maxLength" => 2000];
    private const NON_NEGATIVE = ["type" => "number", "min" => 0];
    private const INVENTORY_QUANTITY = self::NON_NEGATIVE + ["required" => true];
    private const INVENTORY_SYSTEM_QUANTITY = [
        "type" => "number",
        "min" => "-".Numbers::DEFAULTS["default_max_value"],
        "max" => Numbers::DEFAULTS["default_max_value"],
        "decimal" => "0,".Numbers::MAX_PRECISION,
        "messages" => ["decimal" => "El stock de referencia admite hasta ".Numbers::MAX_PRECISION." decimales."],
    ];
    private const DATE_ORDER = "La fecha hasta debe ser igual o posterior a la fecha desde.";

    public const FORMS = [
        "cashRegisterFilters" => [
            "filter.search" => ["maxLength" => 120],
            "filter.date_from" => ["type" => "date", "messages" => ["date" => "Ingresa una fecha desde válida."]],
            "filter.date_to" => ["type" => "date", "afterOrEqual" => "filter.date_from", "messages" => ["date" => "Ingresa una fecha hasta válida.", "afterOrEqual" => self::DATE_ORDER]],
        ],
        "cashMovement" => ["reference" => self::REFERENCE, "note" => self::SHORT_NOTE],
        "cashExpense" => [
            "reference" => self::REFERENCE,
            "concept" => ["maxLength" => 255, "required" => true, "messages" => ["required" => "Ingresa el concepto del gasto."]],
            "description" => self::EXPENSE_NOTE,
            "observation" => self::EXPENSE_NOTE,
        ],
        "cashOpen" => ["opening_amount" => self::NON_NEGATIVE, "observation" => self::SHORT_NOTE],
        "cashClose" => [
            "counted_amount" => self::NON_NEGATIVE,
            "payments" => ["type" => "array", "maxItems" => 50],
            "payments.*.counted_amount" => self::NON_NEGATIVE,
            "inventory_counts" => ["type" => "array", "maxItems" => 500],
            "inventory_counts.*.counted_quantity" => self::INVENTORY_QUANTITY,
            "inventory_counts.*.system_quantity" => self::INVENTORY_SYSTEM_QUANTITY,
            "inventory_counts.*.observation" => self::NOTE,
            "observation" => self::SHORT_NOTE,
        ],
        "cashInventoryCountBatch" => [
            "inventory_counts" => ["type" => "array", "minItems" => 1, "maxItems" => 50, "required" => true],
            "inventory_counts.*.counted_quantity" => self::INVENTORY_QUANTITY,
            "inventory_counts.*.system_quantity" => self::INVENTORY_SYSTEM_QUANTITY + ["required" => true],
            "inventory_counts.*.observation" => self::NOTE,
        ],
        "serviceOpen" => [
            "session_type" => ["maxLength" => 30, "required" => true],
            "scheduled_at" => ["type" => "date", "dateTime" => true, "messages" => ["date" => "Ingresa una fecha y hora válidas."]],
            "expected_end_at" => ["type" => "date", "dateTime" => true, "after" => "scheduled_at", "messages" => [
                "date" => "Ingresa una fecha y hora válidas.",
                "after" => "El fin esperado debe ser posterior a la fecha programada.",
            ]],
            "tolerance_minutes" => ["type" => "integer", "min" => 0, "max" => 1440],
            "queue_code" => ["maxLength" => 30],
            "observation" => self::NOTE,
        ],
        "serviceItem" => ["observation" => self::NOTE],
        "serviceReassign" => ["note" => self::NOTE],
        "servicePause" => ["reason" => self::NOTE],
        "serviceCancel" => ["reason" => self::NOTE + ["required" => true]],
        "customerDirectoryFilters" => ["word" => ["maxLength" => 255]],
        "trackingSubscriptionManual" => [
            "duration_value" => ["type" => "integer", "min" => 1, "max" => 9999],
            "attendance_limit_per_day" => ["type" => "integer", "min" => 1, "max" => 999],
            "observation" => self::NOTE,
        ],
        "trackingSubscriptionRenew" => [
            "attendance_limit_per_day" => ["type" => "integer", "min" => 1, "max" => 100],
            "observation" => ["maxLength" => 1000],
        ],
        "trackingSubscriptionCancel" => ["motive" => self::SHORT_NOTE],
        "trackingAttendance" => ["observation" => self::NOTE],
        "trackingAttendanceBatch" => [
            "customers" => ["type" => "array", "minItems" => 1, "maxItems" => 200, "required" => true],
            "customers.*.customer_document_number" => ["maxLength" => 30],
            "observation" => self::NOTE,
        ],
        "trackingAttendanceCorrection" => ["reason" => self::NOTE + ["required" => true, "messages" => ["required" => "Ingresa el motivo de la corrección."]]],
        "trackingAttendanceReview" => ["note" => self::NOTE],
        "trackingAttendanceCancel" => ["motive" => self::SHORT_NOTE],
    ];
}
