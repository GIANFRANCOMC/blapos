<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Rules\System\Defaults\{ExistsInTenant};
use App\Services\System\General\{AutomaticMasterDataService};

final class RegisterCustomerFingerprintRequest extends CompanyFormRequest {

    public function authorize(): bool {

        return parent::authorize()
            && AutomaticMasterDataService::enabled(AutomaticMasterDataService::CUSTOMER_FINGERPRINT_REGISTRATION);

    }

    public function rules(): array {

        return [
            "biometric_device_id" => [
                "bail",
                "required",
                "integer",
                new ExistsInTenant(
                    "biometric_devices",
                    ["status" => "active"],
                    "El dispositivo biométrico no está disponible."
                ),
            ],
            "device_user_id" => ["nullable", "integer", SystemFormLimits::rule("customerFingerprint", "device_user_id", "min")],
            "finger_index" => ["nullable", "integer", SystemFormLimits::rule("customerFingerprint", "finger_index", "min"), SystemFormLimits::rule("customerFingerprint", "finger_index", "max")],
        ];

    }

}
