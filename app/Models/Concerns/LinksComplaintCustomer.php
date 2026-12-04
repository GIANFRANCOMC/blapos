<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\System\Customers\Customers\{CustomerComplaintLink};

trait LinksComplaintCustomer {
    protected static function bootLinksComplaintCustomer(): void {
        static::creating(static function($complaint): void {
            $complaint->customer_id = CustomerComplaintLink::resolve((int) $complaint->identity_document_type_id, $complaint->document_number);
        });
    }
}
