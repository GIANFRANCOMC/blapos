<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\BookComplaints;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use Illuminate\Foundation\Http\{FormRequest};

class UpdateBookComplaintRequest extends FormRequest {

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
            "admin_response" => ["nullable", "string", SystemFormLimits::rule("bookComplaintResponse", "admin_response"), "required_if:status,resolved"],
            "public_response" => ["nullable", "string", SystemFormLimits::rule("bookComplaintResponse", "public_response"), "required_if:status,resolved"],
            "status_note" => ["nullable", "string", SystemFormLimits::rule("bookComplaintResponse", "status_note")],
            "status" => "required|string|in:pending,in_progress,resolved",
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("bookComplaintResponse") + [
            "admin_response.required_if" => "Campo obligatorio al resolver la reclamación.",
            "public_response.required_if" => "Campo obligatorio al resolver la reclamación.",
        ] + parent::messages();

    }

}
