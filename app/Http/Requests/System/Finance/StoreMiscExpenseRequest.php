<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Finance;

use App\Helpers\System\{Numbers};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Rules\System\Defaults\{ExistsInTenant};

final class StoreMiscExpenseRequest extends CompanyFormRequest {

    public function rules(): array {

        return [
            "branch_id" => ["nullable", "integer", new ExistsInTenant("branches")],
            "cash_session_id" => ["nullable", "integer", new ExistsInTenant("cash_sessions", ["status" => "open"])],
            "payment_method_id" => ["nullable", "integer", new ExistsInTenant("payment_methods")],
            "currency_id" => ["required", "integer", new ExistsInTenant("currencies", ["status" => "active"])],
            "misc_expense_category_id" => ["nullable", "integer", new ExistsInTenant("misc_expense_categories", ["status" => "active"])],
            "responsible_user_id" => ["nullable", "integer", new ExistsInTenant("users", ["status" => "active"])],
            "expense_date" => ["required", "date_format:Y-m-d"],
            "reference" => ["nullable", "string", "max:100"],
            "concept" => ["required", "string", "max:255"],
            "amount" => $this->numericRules(min: Numbers::decimalStep(), required: true),
            "description" => ["nullable", "string", "max:2000"],
            "observation" => ["nullable", "string", "max:2000"],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["reference", "concept", "description", "observation"];

    }

}
