<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Rules\System\Defaults\{ExistsInTenant};

final class StoreCashRegisterMovementRequest extends CashRegisterContextRequest {
    public function rules(): array {
        return array_merge((new StoreCashMovementRequest)->rules(), parent::rules(), [
            "cash_session_id" => ["required", "integer", new ExistsInTenant("cash_sessions", ["status" => "open", "cash_register_id" => (int) $this->route("id")], "El turno seleccionado no está abierto en esta caja. Actualiza la ficha.")],
            "payment_method_id" => ["nullable", "integer", new ExistsInTenant("payment_methods", customMessage: "El método de pago no está disponible.")],
        ]);
    }

    protected function normalizedStringFields(): array {
        return ["movement_type", "reference", "note"];
    }

    public function messages(): array {

        return SystemFormLimits::messages("cashMovement") + parent::messages();

    }

}
