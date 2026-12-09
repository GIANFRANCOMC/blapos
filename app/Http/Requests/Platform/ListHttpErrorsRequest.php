<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Services\Platform\HttpErrors\{HttpErrorCursor, HttpErrorQueryService};

final class ListHttpErrorsRequest extends FilteredHttpErrorRequest {

    protected const TRIMMED_INPUTS = [...parent::TRIMMED_INPUTS, "cursor"];

    public function rules(): array {

        return [
            ...parent::rules(),
            "per_page" => ["nullable", "integer", "between:1,".HttpErrorQueryService::RECORDS_MAX_PER_PAGE],
            "cursor" => ["nullable", "string", "max:".HttpErrorCursor::MAX_LENGTH],
        ];

    }

    public function messages(): array {

        return parent::messages() + ["cursor.max" => "La página no es válida. Vuelve a buscar."];

    }

}
