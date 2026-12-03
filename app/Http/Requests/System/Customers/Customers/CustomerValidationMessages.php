<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Services\System\Customers\Customers\{CustomerBirthdatePolicy};

/** Shared customer editor messages; field keys and validation rules remain the API contract. */
final class CustomerValidationMessages {

    public static function messages(): array {

        return [
            "identity_document_type_id.required" => "Selecciona el tipo de documento.",
            "identity_document_type_id.integer" => "Selecciona un tipo de documento válido.",
            "document_number.required" => "Ingresa el número de documento.",
            "document_number.string" => "Ingresa el número de documento como texto para conservar sus ceros iniciales.",
            "name.required" => "Ingresa el nombre del cliente.",
            "name.string" => "Ingresa un nombre del cliente válido.",
            "name.max" => "El nombre del cliente debe tener como máximo :max caracteres.",
            "email.email" => "Ingresa un correo válido, por ejemplo nombre@dominio.com.",
            "email.max" => "El correo electrónico debe tener como máximo :max caracteres.",
            "phone_number.string" => "Ingresa el celular como texto para conservar sus prefijos y ceros iniciales.",
            "phone_number.max" => "El celular debe tener como máximo :max caracteres.",
            "emergency_contact_name.required_with" => "Ingresa el nombre del contacto de emergencia o borra su celular.",
            "emergency_contact_name.string" => "Ingresa un nombre válido para el contacto de emergencia.",
            "emergency_contact_name.max" => "El contacto de emergencia debe tener como máximo :max caracteres.",
            "emergency_contact_phone.required_with" => "Ingresa el celular del contacto de emergencia o borra su nombre.",
            "emergency_contact_phone.string" => "Ingresa el celular de emergencia como texto para conservar sus prefijos y ceros iniciales.",
            "emergency_contact_phone.max" => "El celular de emergencia debe tener como máximo :max caracteres.",
            "medical_notes.string" => "Ingresa las observaciones médicas como texto.",
            "medical_notes.max" => "Las observaciones médicas deben tener como máximo :max caracteres.",
            "gender.in" => "Selecciona un género disponible o deja el campo sin seleccionar.",
            "birthdate.date" => "Ingresa una fecha de nacimiento válida.",
            "status.required" => "Selecciona el estado del cliente.",
            "status.in" => "Selecciona Activo o Inactivo como estado del cliente.",
        ];

    }

    public static function attributes(): array {

        return [
            "identity_document_type_id" => "tipo de documento",
            "document_number" => "número de documento",
            "name" => "nombre del cliente",
            "email" => "correo electrónico",
            "phone_number" => "celular",
            "emergency_contact_name" => "contacto de emergencia",
            "emergency_contact_phone" => "celular de emergencia",
            "medical_notes" => "observaciones médicas",
            "gender" => "género",
            "birthdate" => "fecha de nacimiento",
            "status" => "estado del cliente",
        ];

    }

    /** Public UI messages reuse the request copy; dynamic document limits remain placeholders. */
    public static function forClient(string $field, array $definition): array {

        $messages = self::messages();
        $map = ["required" => "required", "type" => $definition["type"] === "integer" ? "integer" : "string",
            "email" => "email", "maxLength" => "max", "allowedValues" => "in", "requiredWith" => "required_with", "date" => "date"];
        $public = [];
        foreach($map as $clientRule => $laravelRule) {

            if(isset($messages[$field.".".$laravelRule])) {

                $public[$clientRule] = $messages[$field.".".$laravelRule];

            }

        }
        if(($definition["format"] ?? null) === "digits") {

            $public += ["digits" => "Usa solo dígitos del 0 al 9.", "minLength" => "Ingresa al menos :min dígitos.", "maxLength" => "Usa como máximo :max dígitos.",
                "exactLength" => "Ingresa :length dígitos.", "lengthRange" => "Usa entre :min y :max dígitos."];

        }
        if($definition["type"] === "date") $public["maxDate"] = CustomerBirthdatePolicy::MESSAGE;

        return $public;

    }

}
