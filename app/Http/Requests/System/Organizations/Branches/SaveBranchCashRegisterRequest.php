<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Rules\System\Defaults\{UniqueInTenant};

final class SaveBranchCashRegisterRequest extends BranchCashRegisterRequest {
    public function rules(): array {
        $registerId = $this->route("registerId") === null ? null : (int) $this->route("registerId");

        return array_merge(parent::rules(), [
            "code" => ["nullable", "string", SystemFormLimits::rule("branchCashRegisters", "code"), new UniqueInTenant("cash_registers", "code", $registerId, [], "código de caja")],
            "name" => ["required", "string", SystemFormLimits::rule("branchCashRegisters", "name"), new UniqueInTenant("cash_registers", "name", $registerId, ["branch_id" => (int) $this->route("branchId")], "nombre de caja")],
            "is_main" => ["nullable", "boolean"],
            "status" => ["required", "in:active,inactive"],
        ]);
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "status"];
    }

    public function messages(): array {
        return SystemFormLimits::messages("branchCashRegisters") + ["name.required" => "Ingresa el nombre de la caja.",
            "status.required" => "Selecciona el estado de la caja."] + parent::messages();
    }
}
