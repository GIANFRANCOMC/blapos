<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Warehouses;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Services\System\Warehouses\Inventory\{InventoryMovementService};
use Illuminate\Validation\{Rule, Validator};

final class StoreInventoryOperationRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "warehouse_id" => ["required", "integer"],
            "movement_type" => ["required", Rule::in(InventoryMovementService::MOVEMENT_TYPES)],
            "origin_type" => ["required", Rule::in(InventoryMovementService::manualOperationOrigins((string) $this->input("movement_type")))],
            "items" => ["required", "array", "min:1", SystemFormLimits::rule("inventoryOperation", "items", "maxItems")],
            "items.*.item_id" => ["required", "integer", "distinct"],
            "items.*.quantity" => ["nullable", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
            "items.*.resulting_balance" => ["nullable", "numeric", "min:0", "max:{$maxValue}", $decimalRule],
            "items.*.unit_cost" => ["nullable", "numeric", "min:0", "max:{$maxValue}", $decimalRule],
            "reason" => ["required", "string", SystemFormLimits::rule("inventoryOperation", "reason")],
        ];

    }

    public function after(): array {

        return [function(Validator $validator): void {

            $requiredField = $this->input("movement_type") === InventoryMovementService::TYPE_CORRECTION
                ? "resulting_balance"
                : "quantity";

            foreach($this->input("items", []) as $index => $item) {

                if(!array_key_exists($requiredField, $item)
                    || $item[$requiredField] === null
                    || $item[$requiredField] === "") {

                    $validator->errors()->add("items.{$index}.{$requiredField}", "Campo obligatorio.");

                }

            }

        }];

    }

    protected function normalizedStringFields(): array {

        return ["movement_type", "origin_type", "reason"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("inventoryOperation") + parent::messages();

    }

}
