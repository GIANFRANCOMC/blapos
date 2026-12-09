<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Devices\BiometricDevices;

class UpdateBiometricDeviceRequest extends BiometricDeviceRequest {

    public function rules(): array {

        return $this->deviceRules("required");

    }

}
