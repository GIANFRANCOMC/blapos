<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Base\{CompanyFormRequest};

final class MiscExpenseFilterRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "word" => ["nullable", "string", "max:120"],
            "status" => ["nullable", "in:active,canceled"],
            "branch_id" => ["nullable", "integer", "min:1"],
            "date_from" => ["nullable", "date_format:Y-m-d"],
            "date_to" => array_merge(["nullable", "date_format:Y-m-d"], $this->filled("date_from") ? ["after_or_equal:date_from"] : []),
            "per_page" => ["nullable", "integer", "min:1", "max:100"],
            "page" => ["prohibited"],
            "cursor" => ["nullable", "string", "max:4096"],
        ];

    }

    public function messages(): array {

        return array_merge(parent::messages(), [
            "date_to.after_or_equal" => "La fecha hasta debe ser igual o posterior a la fecha desde.",
            "page.prohibited" => "Este listado usa navegación anterior y siguiente. Vuelve al inicio para continuar.",
        ]);

    }

}
