<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Customers\Customers;

use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Services\System\Customers\Customers\{CustomerRelatedAccess};

class CustomerRelatedRequest extends CompanyFormRequest {
    public function resource(): string {
        return match((string) $this->route()?->getName()) {
            "customers.subscriptions", "customers.subscriptions.show" => "subscriptions",
            "customers.complaints", "customers.complaints.show", "customers.complaints.attachments.download" => "complaints",
            default => "",
        };
    }

    public function authorize(): bool {
        return parent::authorize() && CustomerRelatedAccess::allows($this->user(), $this->resource());
    }

    public function rules(): array {
        return ["customer_id" => ["prohibited"], "tenant_id" => ["prohibited"], "company_id" => ["prohibited"],
            "subscription_id" => ["prohibited"], "complaint_id" => ["prohibited"], "options" => ["prohibited"]];
    }
}
