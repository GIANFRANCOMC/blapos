<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Rules\System\Defaults\{ExistsInTenant};
use Illuminate\Validation\{Rule};

final class StoreCashWorkspaceExpenseRequest extends CashWorkspaceRequest {
    public function rules(): array {
        $fromRegister = $this->input("cash_source") === "register";

        return array_merge((new StoreMiscExpenseRequest)->rules(), parent::rules(), [
            "cash_source" => ["required", Rule::in(["register", "unlinked"])],
            "branch_id" => $fromRegister ? ["prohibited"] : ["nullable", "integer", new ExistsInTenant("branches")],
            "cash_session_id" => $fromRegister
                ? ["required", "integer", new ExistsInTenant("cash_sessions", ["status" => "open"], "El turno seleccionado ya no está abierto. Selecciona un turno abierto.")]
                : ["prohibited"],
        ]);
    }

    public function messages(): array {
        return array_merge(parent::messages(), SystemFormLimits::messages("cashExpense"), [
            "cash_source.required" => "Indica si el gasto sale de una caja o se registra sin caja.",
            "cash_source.in" => "Selecciona Desde caja o Sin caja.",
            "cash_session_id.required" => "Selecciona el turno abierto del que sale el gasto.",
            "cash_session_id.prohibited" => "Retira el turno de caja para registrar un gasto sin caja.",
            "branch_id.prohibited" => "La sucursal se obtiene del turno de caja seleccionado.",
            "concept.required" => "Ingresa el concepto del gasto.",
            "currency_id.required" => "Selecciona la moneda del gasto.",
            "expense_date.required" => "Ingresa la fecha del gasto.",
        ]);
    }

    protected function normalizedStringFields(): array {
        return ["cash_source", "reference", "concept", "description", "observation"];
    }
}
