<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Services\System\Organizations\Roles\{RolePermissionService};

final class RetryCustomerNotificationRequest extends CustomerNotificationRequest {
    public function authorize(): bool {
        return $this->user() !== null && RolePermissionService::canAccessRoute($this->user(), "customers.retryNotification", "PATCH");
    }

    public function rules(): array {
        return parent::rules() + ["status" => ["prohibited"], "attempts" => ["prohibited"], "max_attempts" => ["prohibited"],
            "next_attempt_at" => ["prohibited"], "to" => ["prohibited"], "body" => ["prohibited"]];
    }
}
