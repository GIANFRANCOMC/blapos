<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;


final class RetryCustomerNotificationRequest extends CustomerNotificationRequest {
    public function rules(): array {
        return parent::rules() + ["status" => ["prohibited"], "attempts" => ["prohibited"], "max_attempts" => ["prohibited"],
            "next_attempt_at" => ["prohibited"], "to" => ["prohibited"], "body" => ["prohibited"]];
    }
}
