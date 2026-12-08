<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Rules\System\Defaults\{ExistsInTenant};

final class StoreCashRegisterExpenseRequest extends CashRegisterContextRequest {
    public function rules(): array {
        return array_merge((new StoreMiscExpenseRequest)->rules(), parent::rules(), [
            "cash_session_id" => ["required", "integer", new ExistsInTenant("cash_sessions", ["status" => "open", "cash_register_id" => (int) $this->route("id")], "El turno seleccionado no está abierto en esta caja. Actualiza la ficha.")],
        ]);
    }

    protected function normalizedStringFields(): array {
        return ["reference", "concept", "description", "observation"];
    }

    public function messages(): array {

        return SystemFormLimits::messages("cashExpense") + parent::messages();

    }

}
