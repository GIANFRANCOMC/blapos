<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

final class HttpErrorTenantOptionsRequest extends HttpErrorReadRequest {

    protected function prepareForValidation(): void {

        if(is_string($this->input("q"))) $this->merge(["q" => trim($this->input("q"))]);

    }

    public function rules(): array {

        return [
            "q" => ["nullable", "string", "max:100"],
            "per_page" => ["nullable", "integer", "between:1,25"],
            "cursor" => ["nullable", "string", "max:4096"],
        ];

    }

}
