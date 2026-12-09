<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Devices\BiometricDevices;

class StoreBiometricDeviceRequest extends BiometricDeviceRequest {

    public function rules(): array {

        return $this->deviceRules("nullable");

    }

}
