<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Sales;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

class StoreSaleDeliveryRequest extends CompanyFormRequest {

    protected function prepareForValidation(): void {

        $this->merge([
            "warehouse_id" => $this->nullableIntegerInput($this->input("warehouse_id")),
            "items" => collect($this->input("items", []))
                ->map(function($item) {

                    if(!is_array($item)) {

                        return $item;

                    }

                    $item["sale_delivery_item_id"] = $this->nullableIntegerFromArray($item, "sale_delivery_item_id");

                    $item["quantity"] = $this->normalizeDecimalFromArray($item, "quantity");

                    return $item;

                })
                ->values()
                ->all(),
        ]);

    }

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "warehouse_id" => "required|integer",
            "delivered_at" => "nullable|date",
            "observation" => "nullable|string|".SystemFormLimits::rule("saleDelivery", "observation"),
            "items" => "required|array|min:1|".SystemFormLimits::rule("saleDelivery", "items", "maxItems"),
            "items.*.sale_delivery_item_id" => "required|integer",
            "items.*.quantity" => "required|numeric|min:0|max:$maxValue|$decimalRule",
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("saleDelivery") + [
            "warehouse_id.required" => "Selecciona el almacén desde donde se entregará.",
            "items.required" => "Indica al menos un producto a entregar.",
            "items.*.quantity.numeric" => "La cantidad debe ser un número válido.",
            "items.*.quantity.max" => "La cantidad supera el máximo permitido.",
        ];

    }

}
