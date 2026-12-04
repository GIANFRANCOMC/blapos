<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Models\System\Organizations\{BookComplaint, User};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantStoragePath};
use Illuminate\Database\Query\{Builder};
use Illuminate\Support\Facades\{DB, Storage};

final class CustomerComplaintService {
    public function page(int $customerId, array $input, User $actor): array {
        CustomerRelatedAccess::authorize($actor, "complaints");
        $customer = CustomerRelatedPage::customer($customerId);
        $filters = CustomerRelatedPage::filters($input);
        $branches = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);
        $query = $this->owned($customerId, $branches, $filters);

        return ["customer" => CustomerRelatedPage::identity($customer), "filters" => $filters,
            "available_statuses" => [["code" => "all", "label" => "Todos los estados"], ...BookComplaint::getStatuses()],
            "available_types" => [["code" => "all", "label" => "Todos los tipos"], ...BookComplaint::getTypes()],
            "available_branches" => CompanyReferenceDataService::forUser((int) $actor->id)->activeBranchOptions(),
            "page" => CustomerRelatedPage::make($query, "book_complaints", "complaints", $customerId, $filters, $actor, $branches, $input["cursor"] ?? null, fn($row) => $this->record($row))];
    }

    public function detail(int $customerId, int $complaintId, User $actor): array {
        CustomerRelatedAccess::authorize($actor, "complaints");
        $customer = CustomerRelatedPage::customer($customerId);
        $row = $this->owned($customerId, AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH))
            ->leftJoin("identity_document_types", "identity_document_types.id", "=", "book_complaints.identity_document_type_id")
            ->leftJoin("users AS responder", "responder.id", "=", "book_complaints.responded_by")
            ->addSelect(["book_complaints.description", "book_complaints.request", "book_complaints.admin_response", "book_complaints.public_response", "book_complaints.evidence",
                "book_complaints.name AS declared_name", "book_complaints.document_number AS declared_document_number",
                "identity_document_types.id AS declared_document_type_id", "identity_document_types.name AS declared_document_type_name", "identity_document_types.code AS declared_document_type_code",
                "responder.id AS responder_id", "responder.name AS responder_name"])->where("book_complaints.id", $complaintId)->first();
        abort_if($row === null, 404);
        $attachments = DB::table("book_complaint_attachments")->where("book_complaint_id", $complaintId)
            ->orderBy("id")->get(["id", "file_name", "mime_type", "file_size"])
            ->map(static fn($attachment) => ["id" => (int) $attachment->id, "file_name" => $attachment->file_name,
                "mime_type" => $attachment->mime_type, "file_size" => (int) $attachment->file_size,
                "download_url" => route("customers.complaints.attachments.download", ["id" => $customerId, "complaint" => $complaintId, "attachment" => $attachment->id])])->all();

        return ["customer" => CustomerRelatedPage::identity($customer), "complaint" => $this->record($row) + [
            "description" => $row->description, "request" => $row->request, "admin_response" => $row->admin_response,
            "public_response" => $row->public_response, "evidence" => $row->evidence,
            "responded_by" => $row->responder_id === null ? null : ["id" => (int) $row->responder_id, "name" => $row->responder_name],
            "declared_customer" => ["name" => $row->declared_name, "document_number" => $row->declared_document_number,
                "identity_document_type" => ["id" => (int) $row->declared_document_type_id, "name" => $row->declared_document_type_name, "code" => $row->declared_document_type_code]],
            "declared_identity_differs" => $row->declared_name !== $customer["name"] || $row->declared_document_number !== $customer["document_number"] || (int) $row->declared_document_type_id !== $customer["identity_document_type_id"],
            "attachments" => $attachments]];
    }

    public function attachment(int $customerId, int $complaintId, int $attachmentId, User $actor): object {
        CustomerRelatedAccess::authorize($actor, "complaints");
        CustomerRelatedPage::customer($customerId);
        $owned = $this->owned($customerId, AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH))->where("book_complaints.id", $complaintId)->exists();
        abort_unless($owned, 404);
        $attachment = DB::table("book_complaint_attachments")->where("book_complaint_id", $complaintId)->where("id", $attachmentId)
            ->first(["id", "file_name", "mime_type", "file_path"]);
        abort_if($attachment === null, 404);
        $prefix = TenantStoragePath::for("complaints/{$complaintId}")."/";
        abort_unless(str_starts_with($attachment->file_path, $prefix) && !str_contains($attachment->file_path, "..")
            && !str_contains($attachment->file_path, "\\") && Storage::disk("local")->exists($attachment->file_path), 404);

        return $attachment;
    }

    private function owned(int $customerId, ?array $branches, array $filters = []): Builder {
        $query = DB::table("book_complaints")->join("branches", "branches.id", "=", "book_complaints.branch_id")
            ->select(["book_complaints.id", "book_complaints.tracking_code", "book_complaints.type", "book_complaints.status", "book_complaints.created_at", "book_complaints.responded_at",
                "branches.id AS branch_id", "branches.name AS branch_name"]);

        return CustomerRelatedPage::constrain($query, "book_complaints", $customerId, $branches, $filters);
    }

    private function record(object $row): array {
        return ["id" => (int) $row->id, "tracking_code" => $row->tracking_code, "type" => $row->type,
            "formatted_type" => BookComplaint::getTypes("first", $row->type)["label"] ?? $row->type,
            "status" => $row->status, "formatted_status" => BookComplaint::getStatuses("first", $row->status)["label"] ?? $row->status,
            "created_at" => $row->created_at, "responded_at" => $row->responded_at,
            "branch" => ["id" => (int) $row->branch_id, "name" => $row->branch_name]];
    }
}
