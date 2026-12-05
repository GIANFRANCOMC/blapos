<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Models\System\Customers\{SubscriptionEmail};
use Illuminate\Validation\{Rule};

final class ListCustomerNotificationsRequest extends CustomerNotificationRequest {
    public function rules(): array {
        return parent::rules() + [
            "status" => ["nullable", Rule::in(["all", ...array_column(SubscriptionEmail::getStatuses(), "code")])],
            "type" => ["nullable", Rule::in(["all", ...array_column(SubscriptionEmail::getTypes(), "code")])],
            "start_date" => ["nullable", "date_format:Y-m-d"],
            "end_date" => ["nullable", "date_format:Y-m-d", Rule::when($this->filled("start_date"), ["after_or_equal:start_date"])],
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "sort_direction" => ["sometimes", Rule::in(["asc", "desc"])],
            "cursor" => ["nullable", "string", "max:4096"],
        ];
    }

    public function messages(): array {
        return parent::messages() + ["end_date.after_or_equal" => "La fecha final no puede ser anterior a la inicial.",
            "status.in" => "Selecciona un estado de envío válido.", "type.in" => "Selecciona un tipo de notificación válido."];
    }
}
