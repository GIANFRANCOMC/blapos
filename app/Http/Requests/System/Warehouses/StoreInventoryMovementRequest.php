<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Warehouses;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Services\System\Warehouses\Inventory\{InventoryMovementService};
use Illuminate\Validation\{Rule, Validator};

final class StoreInventoryMovementRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "warehouse_id" => ["required", "integer"],
            "item_id" => ["required", "integer"],
            "movement_type" => ["required", Rule::in(InventoryMovementService::MOVEMENT_TYPES)],
            "origin_type" => ["required", Rule::in(InventoryMovementService::manualOperationOrigins((string) $this->input("movement_type")))],
            "quantity" => ["nullable", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
            "resulting_balance" => ["nullable", "numeric", "min:0", "max:{$maxValue}", $decimalRule],
            "reason" => ["required", "string", "max:255"],
        ];

    }

    public function after(): array {

        return [function(Validator $validator): void {

            $requiredField = $this->input("movement_type") === InventoryMovementService::TYPE_CORRECTION
                ? "resulting_balance"
                : "quantity";

            if(!$this->filled($requiredField)) {

                $validator->errors()->add($requiredField, "Campo obligatorio.");

            }

        }];

    }

    protected function normalizedStringFields(): array {

        return ["movement_type", "origin_type", "reason"];

    }

}
