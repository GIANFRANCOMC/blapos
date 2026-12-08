<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\BookComplaints;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Foundation\Http\{FormRequest};

class StoreBookComplaintRequest extends FormRequest {

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool {

        return true;

    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array {

        return [
            "admin_response" => ["required", "string", SystemFormLimits::rule("bookComplaintCreate", "admin_response")],
            "status" => "required|string|in:pending,in_progress,resolved",
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("bookComplaintCreate") + parent::messages();

    }

}
