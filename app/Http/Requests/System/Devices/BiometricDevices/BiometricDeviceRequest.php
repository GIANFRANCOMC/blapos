<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Devices\BiometricDevices;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Rules\System\Defaults\{ExistsInTenant};
use App\Services\System\Devices\BiometricDevices\{BiometricDeviceService};
use Illuminate\Foundation\Http\{FormRequest};
use Illuminate\Validation\{Validator};

abstract class BiometricDeviceRequest extends FormRequest {

    private ?int $resolvedModelId = null;

    public function authorize(): bool {

        return true;

    }

    protected function deviceRules(string $statusRequirement): array {

        return [
            "branch_id" => ["required", "integer", new ExistsInTenant("branches", [], null)],
            "biometric_device_model_id" => ["required_without:model", "nullable", "integer", new ExistsInTenant("biometric_device_models", [], null)],
            "model" => ["required_without:biometric_device_model_id", "nullable", "string", SystemFormLimits::rule("biometricDevices", "model")],
            "brand" => ["nullable", "string", SystemFormLimits::rule("biometricDevices", "brand")],
            "name" => ["required", "string", SystemFormLimits::rule("biometricDevices", "name")],
            "description" => ["nullable", "string", SystemFormLimits::rule("biometricDevices", "description")],
            "serial_number" => ["nullable", "string", SystemFormLimits::rule("biometricDevices", "serial_number")],
            "ip_address" => "required|ip",
            "port" => ["nullable", "integer", SystemFormLimits::rule("biometricDevices", "port", "min"), SystemFormLimits::rule("biometricDevices", "port", "max")],
            "device_id" => ["nullable", "string", SystemFormLimits::rule("biometricDevices", "device_id")],
            "status" => $statusRequirement."|in:active,inactive",
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("biometricDevices") + parent::messages();

    }

    public function after(): array {

        return [function(Validator $validator): void {
            if($this->filled("biometric_device_model_id") || $validator->errors()->hasAny(["biometric_device_model_id", "model", "brand"])) {
                return;
            }

            $this->resolvedModelId = BiometricDeviceService::findActiveModelIdByName(
                $this->input("model"),
                $this->input("brand")
            );

            if($this->resolvedModelId === null) {
                $validator->errors()->add("model", "Selecciona un modelo disponible para la marca indicada.");
            }
        }];

    }

    public function deviceData(): array {

        $data = $this->safe()->except(["brand", "model"]);
        $data["biometric_device_model_id"] = (int) ($data["biometric_device_model_id"] ?? $this->resolvedModelId);

        return $data;

    }

}
