<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Organizations\Branches;

use App\Rules\System\Defaults\{UniqueInTenant};

final class SaveBranchCashRegisterRequest extends BranchCashRegisterRequest {
    public function rules(): array {
        $registerId = $this->route("registerId") === null ? null : (int) $this->route("registerId");

        return array_merge(parent::rules(), [
            "code" => ["nullable", "string", "max:30", new UniqueInTenant("cash_registers", "code", $registerId, [], "código de caja")],
            "name" => ["required", "string", "max:100", new UniqueInTenant("cash_registers", "name", $registerId, ["branch_id" => (int) $this->route("branchId")], "nombre de caja")],
            "is_main" => ["nullable", "boolean"],
            "status" => ["required", "in:active,inactive"],
        ]);
    }

    protected function normalizedStringFields(): array {
        return ["code", "name", "status"];
    }

    public function messages(): array {
        return array_merge(parent::messages(), ["name.required" => "Ingresa el nombre de la caja.", "name.max" => "El nombre de la caja debe tener como máximo 100 caracteres.",
            "code.max" => "El código debe tener como máximo 30 caracteres.", "status.required" => "Selecciona el estado de la caja."]);
    }
}
