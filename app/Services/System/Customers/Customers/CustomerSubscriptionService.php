<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Models\System\Customers\{Subscription};
use App\Models\System\Organizations\{User};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Organizations\{AccessScopeService};
use Illuminate\Database\Query\{Builder};
use Illuminate\Support\Facades\{DB};

final class CustomerSubscriptionService {
    public function page(int $customerId, array $input, User $actor): array {
        CustomerRelatedAccess::authorize($actor, "subscriptions");
        $customer = CustomerRelatedPage::customer($customerId);
        $filters = CustomerRelatedPage::filters($input);
        $branches = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);
        $query = CustomerRelatedPage::constrain($this->query(), "subscriptions", $customerId, $branches, $filters);

        return ["customer" => CustomerRelatedPage::identity($customer), "as_of_date" => CustomerBirthdatePolicy::current()["today"], "filters" => $filters,
            "available_statuses" => [["code" => "all", "label" => "Todos los estados"], ...Subscription::getStatuses()],
            "available_types" => [["code" => "all", "label" => "Todos los tipos"], ...Subscription::getTypes()],
            "available_branches" => CompanyReferenceDataService::forUser((int) $actor->id)->activeBranchOptions(),
            "page" => CustomerRelatedPage::make($query, "subscriptions", "subscriptions", $customerId, $filters, $actor, $branches, $input["cursor"] ?? null, fn($row) => $this->record($row))];
    }

    public function detail(int $customerId, int $subscriptionId, User $actor): array {
        CustomerRelatedAccess::authorize($actor, "subscriptions");
        $customer = CustomerRelatedPage::customer($customerId);
        $query = CustomerRelatedPage::constrain($this->query(), "subscriptions", $customerId, AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH));
        $row = $query->leftJoin("sales_header", "sales_header.id", "=", "subscriptions.sale_header_id")
            ->leftJoin("series", "series.id", "=", "sales_header.serie_id")
            ->leftJoin("users AS author", "author.id", "=", "subscriptions.created_by")
            ->leftJoin("users AS canceller", "canceller.id", "=", "subscriptions.canceled_by")
            ->addSelect(["subscriptions.observation", "subscriptions.motive", "subscriptions.renewed_from_id", "subscriptions.canceled_at",
                "sales_header.id AS sale_id", "series.code AS serie_code", "series.number AS serie_number", "sales_header.sequential",
                "author.id AS author_id", "author.name AS author_name", "canceller.id AS canceller_id", "canceller.name AS canceller_name"])
            ->where("subscriptions.id", $subscriptionId)->first();
        abort_if($row === null, 404);
        $record = $this->record($row) + ["observation" => $row->observation, "motive" => $row->motive,
            "renewed_from_id" => $row->renewed_from_id === null ? null : (int) $row->renewed_from_id,
            "sale" => $row->sale_id === null ? null : ["id" => (int) $row->sale_id, "reference" => $row->serie_code.$row->serie_number."-".str_pad((string) $row->sequential, 8, "0", STR_PAD_LEFT)],
            "created_by" => $row->author_id === null ? null : ["id" => (int) $row->author_id, "name" => $row->author_name],
            "canceled_at" => $row->canceled_at,
            "canceled_by" => $row->canceller_id === null ? null : ["id" => (int) $row->canceller_id, "name" => $row->canceller_name]];

        return ["customer" => CustomerRelatedPage::identity($customer), "as_of_date" => CustomerBirthdatePolicy::current()["today"], "subscription" => $record];
    }

    private function query(): Builder {
        return DB::table("subscriptions")->join("branches", "branches.id", "=", "subscriptions.branch_id")
            ->leftJoin("sales_body", "sales_body.id", "=", "subscriptions.sale_body_id")
            ->select(["subscriptions.id", "subscriptions.type", "subscriptions.status", "subscriptions.created_at", "subscriptions.start_date", "subscriptions.end_date",
                "subscriptions.duration_type", "subscriptions.duration_value", "subscriptions.attendance_limit_per_day",
                "branches.id AS branch_id", "branches.name AS branch_name", "sales_body.name AS plan_name"]);
    }

    private function record(object $row): array {
        $presentation = new Subscription(["duration_type" => $row->duration_type, "duration_value" => $row->duration_value, "end_date" => $row->end_date]);

        return ["id" => (int) $row->id, "type" => $row->type, "formatted_type" => Subscription::getTypes("first", $row->type)["label"] ?? $row->type,
            "status" => $row->status, "formatted_status" => Subscription::getStatuses("first", $row->status)["label"] ?? $row->status,
            "created_at" => $row->created_at, "start_date" => $row->start_date, "end_date" => $row->end_date,
            "duration_type" => $row->duration_type, "duration_value" => $row->duration_value === null ? null : (int) $row->duration_value,
            "formatted_duration" => $presentation->formatted_duration, "attendance_limit_per_day" => $row->attendance_limit_per_day === null ? null : (int) $row->attendance_limit_per_day,
            "remaining_days" => $presentation->remaining_days, "remaining_time_label" => $presentation->remaining_time_label,
            "plan_name" => $row->plan_name, "branch" => ["id" => (int) $row->branch_id, "name" => $row->branch_name]];
    }
}
