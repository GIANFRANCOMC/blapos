<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Sales;

use App\Http\Requests\System\Finance\{CashWorkspaceRequest};
use App\Models\System\Organizations\{User};
use App\Services\System\Sales\{SaleRefundService};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Validation\{Rule};

final class StoreSaleRefundRequest extends CashWorkspaceRequest {
    public function authorize(): bool {
        $actor = $this->user();

        return $actor instanceof User && SaleRefundService::canRefund($actor);
    }

    protected function failedAuthorization(): void {
        throw new AuthorizationException("Necesitas permiso de reembolso y de registro de movimientos de caja.");
    }

    public function rules(): array {
        return array_merge(parent::rules(), [
            "cash_session_id" => ["required", "integer", "min:1"],
            "reason" => ["required", "string", "max:500"],
            "confirmation_token" => ["required", "string", "max:8192"],
            "confirmed" => ["required", "boolean", Rule::in([true, 1, "1"])],
            "payment_references" => ["present", "array", "max:100"],
            "payment_references.*" => ["array:sale_payment_id,reference"],
            "payment_references.*.sale_payment_id" => ["required", "integer", "min:1", "distinct"],
            "payment_references.*.reference" => ["nullable", "string", "max:100"],
            "amount" => ["prohibited"],
            "total" => ["prohibited"],
            "paid_amount" => ["prohibited"],
            "currency_id" => ["prohibited"],
            "sale_header_id" => ["prohibited"],
            "payments" => ["prohibited"],
        ]);
    }

    protected function prepareForValidation(): void {
        parent::prepareForValidation();
        $references = $this->input("payment_references");
        if(is_array($references)) {
            $this->merge(["payment_references" => array_map(function($line) {
                if(is_array($line) && is_string($line["reference"] ?? null)) {
                    $reference = trim($line["reference"]);
                    $line["reference"] = $reference !== "" ? $reference : null;
                }

                return $line;
            }, $references)]);
        }
    }

    protected function normalizedStringFields(): array {
        return ["reason", "confirmation_token"];
    }

    public function messages(): array {
        return array_merge(parent::messages(), [
            "cash_session_id.required" => "Selecciona el turno abierto del que se devolvió el dinero.",
            "cash_session_id.integer" => "Selecciona un turno de caja válido.",
            "reason.required" => "Indica el motivo del reembolso.",
            "reason.max" => "El motivo debe tener como máximo 500 caracteres.",
            "confirmed.required" => "Confirma que ya realizaste la devolución del dinero.",
            "confirmed.in" => "Confirma que ya realizaste la devolución del dinero.",
            "confirmation_token.required" => "Vuelve a abrir el reembolso para revisar los importes actuales.",
            "payment_references.present" => "Revisa las referencias de devolución de los pagos originales.",
            "payment_references.array" => "Las referencias deben corresponder a los pagos originales de esta venta.",
            "payment_references.max" => "El reembolso admite hasta 100 pagos originales.",
            "payment_references.*.array" => "Indica sólo el pago original y su referencia de devolución.",
            "payment_references.*.sale_payment_id.required" => "Identifica el pago original de esta referencia.",
            "payment_references.*.sale_payment_id.distinct" => "Cada pago original debe aparecer una sola vez.",
            "payment_references.*.reference.max" => "La referencia de devolución debe tener como máximo 100 caracteres.",
            "prohibited" => "No envíes este dato: el contexto y los importes se obtienen de la venta.",
            "amount.prohibited" => "El importe del reembolso se obtiene de los pagos originales.",
        ]);
    }
}
