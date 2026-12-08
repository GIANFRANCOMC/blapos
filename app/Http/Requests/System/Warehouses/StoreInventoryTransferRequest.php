<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Warehouses;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Enums\System\Warehouses\{InventoryTransferStatus};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use Illuminate\Validation\Rule;

final class StoreInventoryTransferRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "source_warehouse_id" => ["required", "integer", "different:destination_warehouse_id"],
            "destination_warehouse_id" => ["required", "integer"],
            "items" => ["required", "array", "min:1", SystemFormLimits::rule("inventoryTransfer", "items", "maxItems")],
            "items.*.item_id" => ["required", "integer", "distinct"],
            "items.*.quantity" => ["required", "numeric", "gt:0", "max:{$maxValue}", $decimalRule],
            "reason" => ["required", "string", SystemFormLimits::rule("inventoryTransfer", "reason")],
            "status" => ["nullable", Rule::in([
                InventoryTransferStatus::AwaitingDispatch->value,
                InventoryTransferStatus::InTransit->value,
            ])],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["reason"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("inventoryTransfer") + parent::messages();

    }

}
