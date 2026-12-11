<?php

declare(strict_types=1);

namespace App\Http\Requests\Guest;

use Closure;
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Pagination\{Cursor};

final class PublicCatalogRequest extends FormRequest {

    private ?Cursor $catalogCursor = null;

    public function authorize(): bool {

        return true;

    }

    public function rules(): array {

        return [
            "category_id" => ["nullable", "integer", "min:1"],
            "cursor" => ["bail", "nullable", "string", "max:2048", $this->validateCursor(...)],
        ];

    }

    public function catalogCursor(): ?Cursor {

        return $this->catalogCursor;

    }

    private function validateCursor(string $attribute, string $value, Closure $fail): void {

        $decoded = base64_decode(strtr($value, "-_", "+/"), true);
        $parameters = $decoded === false ? null : json_decode($decoded, true, 8);

        if(!is_array($parameters) || count($parameters) !== 4
            || !in_array($parameters["public_type_order"] ?? null, [0, 1, 2, 3], true)
            || !is_string($parameters["name"] ?? null) || mb_strlen($parameters["name"]) > 255
            || !is_int($parameters["id"] ?? null) || $parameters["id"] < 1
            || !is_bool($parameters["_pointsToNextItems"] ?? null)) {
            $fail("No pudimos abrir esa página del catálogo. Vuelve al inicio para continuar.");
            return;
        }

        $direction = $parameters["_pointsToNextItems"];
        unset($parameters["_pointsToNextItems"]);
        $this->catalogCursor = new Cursor($parameters, $direction);

    }

}
