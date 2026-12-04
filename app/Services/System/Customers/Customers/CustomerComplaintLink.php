<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use Illuminate\Support\Facades\{DB};

/** A declared document links a case; it does not authenticate its submitter. */
final class CustomerComplaintLink {
    public static function resolve(int $documentTypeId, mixed $documentNumber): ?int {
        if($documentTypeId <= 0 || !is_string($documentNumber) || trim($documentNumber) === "") return null;
        $ids = DB::table("customers AS customer")
            ->join("identity_document_types AS document_type", "document_type.id", "=", "customer.identity_document_type_id")
            ->where("customer.identity_document_type_id", $documentTypeId)
            ->where("customer.document_number", $documentNumber)
            ->whereRaw("BINARY customer.document_number = BINARY ?", [$documentNumber])
            ->whereRaw("NOT (document_type.code = 'doc.trib.no.dom.sin.ruc' AND BINARY customer.document_number = BINARY '999999999')")
            ->limit(2)->pluck("customer.id");

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
