<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Users;

use App\Models\System\Organizations\{User};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\{Rule};

final class UserDirectoryRequest extends FormRequest {

    public function authorize(): bool {

        return true;

    }

    public function rules(): array {

        return [
            "filter_by" => ["nullable", "string"],
            "word" => ["nullable", "string"],
            "status" => ["nullable", Rule::in(array_column(User::getStatuses(), "code"))],
            "sort_direction" => ["nullable", "in:asc,desc"],
        ];

    }

}
