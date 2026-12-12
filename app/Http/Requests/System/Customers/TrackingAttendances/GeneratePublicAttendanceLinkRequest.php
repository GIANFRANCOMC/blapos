<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\TrackingAttendances;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Services\System\Customers\Tracking\{PublicAttendanceLinkService};

final class GeneratePublicAttendanceLinkRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "format" => ["sometimes", "in:json"],
            "expires_in_minutes" => [
                "sometimes",
                "integer",
                "min:".PublicAttendanceLinkService::MIN_MINUTES,
                "max:".PublicAttendanceLinkService::MAX_MINUTES,
            ],
        ];
    }

}
