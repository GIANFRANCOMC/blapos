<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Models\System\Tenancy\{PlatformUser};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\{Validator};

abstract class HttpErrorReadRequest extends FormRequest {

    protected const TRIMMED_INPUTS = [];

    public function authorize(): bool {

        return $this->attributes->get("platformUser") instanceof PlatformUser;

    }

    protected function prepareForValidation(): void {

        foreach(static::TRIMMED_INPUTS as $field) {

            $value = $this->input($field);
            if(is_string($value)) $this->merge([$field => trim($value)]);

        }

    }

    public function withValidator(Validator $validator): void {

        $validator->after(function(Validator $validator): void {

            foreach(array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {

                $validator->errors()->add((string) $field, "Este filtro no está disponible.");

            }

        });

    }

}
