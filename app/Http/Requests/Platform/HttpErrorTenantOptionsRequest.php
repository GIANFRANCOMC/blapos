<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Services\Platform\HttpErrors\{HttpErrorCursor, HttpErrorQueryService};

final class HttpErrorTenantOptionsRequest extends HttpErrorReadRequest {

    protected const TRIMMED_INPUTS = ["q"];

    public function rules(): array {

        return [
            ...PlatformFormFields::rules(PlatformFormFields::TENANT_OPTIONS),
            "per_page" => ["nullable", "integer", "between:1,".HttpErrorQueryService::TENANT_OPTIONS_MAX_PER_PAGE],
            "cursor" => ["nullable", "string", "max:".HttpErrorCursor::MAX_LENGTH],
        ];

    }

    public function messages(): array {

        return PlatformFormFields::messages(PlatformFormFields::TENANT_OPTIONS);

    }

}
