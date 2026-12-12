<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Base\{CompanyFormRequest};

class CustomerNotificationRequest extends CompanyFormRequest {
    public function rules(): array {
        return ["customer_id" => ["prohibited"], "tenant_id" => ["prohibited"], "company_id" => ["prohibited"],
            "model_id" => ["prohibited"], "model_type" => ["prohibited"], "options" => ["prohibited"]];
    }
}
