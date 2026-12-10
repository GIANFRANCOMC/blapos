<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Models\System\Finance\{CashSession};
use App\Services\System\Finance\{CashRegisterAccess};

final class CashInventoryCountRequest extends CashWorkspaceRequest {

    private const FORM = "cashInventoryCountBatch";

    public function authorize(): bool {

        if(!parent::authorize()) return false;

        $registerIds = CashRegisterAccess::allowedIds((int) $this->user()->id);
        CashSession::query()
            ->when($registerIds !== null, fn($query) => $query->whereIn("cash_register_id", $registerIds))
            ->findOrFail((int) $this->route("id"), ["id"]);

        return true;

    }

    public function rules(): array {

        return parent::rules() + match(true) {
            $this->routeIs("cash_sessions.inventory-count.page") => [
                "cursor" => ["nullable", "string", "max:4096"],
                "pending_only" => ["nullable", "boolean"],
                "page" => ["prohibited"],
                "per_page" => ["prohibited"],
                "inventory_counts" => ["prohibited"],
            ],
            $this->routeIs("cash_sessions.inventory-count.save") => [
                "inventory_counts" => [
                    "bail", "required", "array",
                    SystemFormLimits::rule(self::FORM, "inventory_counts", "minItems"),
                    SystemFormLimits::rule(self::FORM, "inventory_counts", "maxItems"),
                    static function(string $attribute, array $value, $fail): void {
                        if(!array_is_list($value)) $fail("Envía las filas del conteo como una lista.");
                    },
                ],
                "inventory_counts.*" => ["required", "array:warehouse_id,item_id,counted_quantity,system_quantity,observation"],
                "inventory_counts.*.warehouse_id" => ["required", "integer", "min:1"],
                "inventory_counts.*.item_id" => ["required", "integer", "min:1"],
                "inventory_counts.*.counted_quantity" => [
                    "required", "numeric", SystemFormLimits::rule(self::FORM, "inventory_counts.*.counted_quantity", "min"),
                    "max:".$this->numericMaxValue(), $this->decimalRule(),
                ],
                "inventory_counts.*.system_quantity" => [
                    "required", "numeric",
                    SystemFormLimits::rule(self::FORM, "inventory_counts.*.system_quantity", "min"),
                    SystemFormLimits::rule(self::FORM, "inventory_counts.*.system_quantity", "max"),
                    SystemFormLimits::rule(self::FORM, "inventory_counts.*.system_quantity", "decimal"),
                ],
                "inventory_counts.*.observation" => ["nullable", "string", SystemFormLimits::rule(self::FORM, "inventory_counts.*.observation")],
            ],
            default => ["inventory_counts" => ["prohibited"]],
        };

    }

    public function messages(): array {

        return SystemFormLimits::messages(self::FORM) + parent::messages();

    }

}
