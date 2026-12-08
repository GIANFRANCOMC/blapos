<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Validation;

final class EssentialsFormLimits {

    public const FORMS = [
        "account" => [
            "email" => ["required" => true, "format" => "email", "maxLength" => 100],
            "phone_number" => ["maxLength" => 15],
            "gender" => ["allowedValues" => ["male", "female", "other"], "messages" => ["allowedValues" => "Selecciona una opción válida."]],
            "birthdate" => ["type" => "date", "messages" => ["maxDate" => "La fecha no puede ser futura."]],
        ],
        "systemLogin" => [
            "email" => ["required" => true, "format" => "email"],
            "password" => ["required" => true, "trim" => false],
        ],
        "analyticsPeriod" => [
            "from" => ["type" => "date", "required" => true],
            "to" => ["type" => "date", "required" => true, "afterOrEqual" => "from", "maxSpanDays" => 366,
                "messages" => ["afterOrEqual" => "La fecha final debe ser igual o posterior a la inicial.", "maxDate" => "Selecciona un periodo de hasta :max días."]],
        ],
        "settlementReport" => [
            "type" => ["required" => true, "allowedValues" => ["taxes", "payments"],
                "messages" => ["required" => "Elige cómo agrupar el resumen.", "allowedValues" => "Selecciona una agrupación válida."]],
            "scope" => ["allowedValues" => ["sale", "purchase", "both"], "messages" => ["allowedValues" => "Selecciona un origen válido."]],
            "date_from" => ["type" => "date"],
            "date_to" => ["type" => "date", "afterOrEqual" => "date_from",
                "messages" => ["afterOrEqual" => "La fecha final debe ser igual o posterior a la inicial."]],
        ],
    ];

}
