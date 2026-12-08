<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Users;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{ExistsInTenant};

final class RegisterUserFingerprintRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "biometric_device_id" => [
                "bail",
                "required",
                "integer",
                new ExistsInTenant("biometric_devices", ["status" => "active"], "El dispositivo biometrico no esta disponible."),
            ],
            "device_user_id" => ["nullable", "integer", SystemFormLimits::rule("staffFingerprint", "device_user_id", "min")],
            "finger_index" => ["nullable", "integer", SystemFormLimits::rule("staffFingerprint", "finger_index", "min"), SystemFormLimits::rule("staffFingerprint", "finger_index", "max")],
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("staffFingerprint") + parent::messages();

    }

}
