<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Models\System\Tenancy\PlatformUser;
use Illuminate\Foundation\Http\FormRequest;

abstract class PlatformFormRequest extends FormRequest {

    protected const FORM = "";

    public function authorize(): bool {

        return $this->attributes->get("platformUser") instanceof PlatformUser;

    }

    public function rules(): array {

        return PlatformFormFields::rules(static::FORM);

    }

    public function messages(): array {

        return PlatformFormFields::messages(static::FORM);

    }

}
