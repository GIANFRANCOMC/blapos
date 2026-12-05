<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Models\System\Customers\{Customer, Subscription, SubscriptionEmail};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService, BusinessAuditService};
use Carbon\{CarbonImmutable};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};

/** Customer-owned membership mail; transport and generation remain unchanged. */
final class CustomerNotificationService {
    private const COLUMNS = ["id", "to", "subject", "type", "status", "attempts", "max_attempts", "created_at", "next_attempt_at", "sent_at", "failed_at"];

    public function page(int $customerId, array $input, User $actor): array {
        $this->authorize($actor);
        $customer = $this->customer($customerId);
        $filters = ["status" => $input["status"] ?? "all", "type" => $input["type"] ?? "all", "start_date" => $input["start_date"] ?? null, "end_date" => $input["end_date"] ?? null]
            + (($input["sort_direction"] ?? null) === "asc" ? ["sort_direction" => "asc"] : []);
        $branches = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);
        $context = CustomerNotificationCursor::context($customerId, (int) $actor->id, (int) $actor->session_version, $filters, $branches);
        $cursor = CustomerNotificationCursor::decode($input["cursor"] ?? null, $context);
        $query = $this->owned($customerId, $branches)->select(self::COLUMNS);
        if($filters["status"] !== "all") $query->where("status", $filters["status"]);
        if($filters["type"] !== "all") $query->where("type", $filters["type"]);
        if($filters["start_date"] !== null) $query->where("created_at", ">=", $filters["start_date"]." 00:00:00");
        if($filters["end_date"] !== null) $query->where("created_at", "<", CarbonImmutable::parse($filters["end_date"])->addDay()->toDateString()." 00:00:00");
        $ascending = ($filters["sort_direction"] ?? null) === "asc";
        $readAscending = $ascending !== $cursor["previous"];
        if($cursor["id"] !== null) $query->where("id", $readAscending ? ">" : "<", $cursor["id"]);
        $records = $query->orderBy("id", $readAscending ? "asc" : "desc")->limit(11)->get();
        $more = $records->count() > 10;
        $records = $records->take(10)->values();
        if($cursor["previous"]) $records = $records->reverse()->values();
        $hasNext = $cursor["previous"] ? $records->isNotEmpty() : $more;
        $hasPrevious = $cursor["previous"] ? $more : $cursor["id"] !== null && $records->isNotEmpty();
        $next = $hasNext ? CustomerNotificationCursor::encode($records->last(), $context, $cursor["expires"], false) : null;
        $previous = $hasPrevious ? CustomerNotificationCursor::encode($records->first(), $context, $cursor["expires"], true) : null;
        $url = fn(?string $value) => $value === null ? null : route("customers.notifications", ["id" => $customerId])."?".http_build_query(array_filter($filters, static fn($filter) => $filter !== null) + ["per_page" => 10, "cursor" => $value], "", "&", PHP_QUERY_RFC3986);
        $retry = RolePermissionService::canAccessRoute($actor, "customers.retryNotification", "PATCH");

        return ["customer" => $customer, "filters" => $filters,
            "available_statuses" => [["code" => "all", "label" => "Todos los estados"], ...SubscriptionEmail::getStatuses()],
            "available_types" => [["code" => "all", "label" => "Todos los tipos"], ...SubscriptionEmail::getTypes()],
            "page" => ["pagination_type" => "cursor", "data" => $records->map(fn($row) => $this->record($row, $retry))->all(), "per_page" => 10, "count" => $records->count(),
                "next_cursor" => $next, "prev_cursor" => $previous, "next_page_url" => $url($next), "prev_page_url" => $url($previous), "has_next_page" => $hasNext, "has_previous_page" => $hasPrevious]];
    }

    public function detail(int $customerId, int $id, User $actor): array {
        $this->authorize($actor);
        $customer = $this->customer($customerId);
        $notification = $this->owned($customerId, AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH))->select([...self::COLUMNS, "body", "last_error"])->findOrFail($id);
        $body = preg_replace('~<(script|style|head)\b[^>]*>.*?</\1\s*>~is', "", (string) $notification->body) ?? "";
        $body = preg_replace('~</(?:p|div|li|h[1-6])\s*>|<br\s*/?>~i', "\n", $body) ?? "";
        $body = strip_tags(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, "UTF-8"));

        return ["customer" => $customer, "notification" => $this->record($notification, RolePermissionService::canAccessRoute($actor, "customers.retryNotification", "PATCH"))
            + ["body_text" => trim($body), "last_error" => $notification->last_error]];
    }

    public function retry(int $customerId, int $id, User $actor): array {
        $this->authorize($actor, true);

        return DB::transaction(function() use ($customerId, $id, $actor): array {
            $this->customer($customerId);
            $notification = $this->owned($customerId, AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH))
                ->select(["id", "model_id", "status", "attempts", "max_attempts", "next_attempt_at", "failed_at", "last_error"])->lockForUpdate()->findOrFail($id);
            abort_if($notification->status !== "failed", 409, "La notificación ya no está fallida. Actualiza el listado.");
            $before = $notification->only(["status", "attempts", "next_attempt_at", "failed_at"]);
            $notification->forceFill(["status" => "pending", "attempts" => 0, "next_attempt_at" => now(), "failed_at" => null, "last_error" => null, "updated_by" => (int) $actor->id])->save();
            BusinessAuditService::record("customers", "retryNotification", "Notificación #{$id} preparada para reintento.", $notification,
                $before, $notification->only(["status", "attempts", "next_attempt_at", "failed_at"]), ["customer_id" => $customerId, "subscription_id" => (string) $notification->model_id], null, (int) $actor->id);

            return ["notification" => ["id" => (int) $notification->id, "status" => "pending", "attempts" => 0, "next_attempt_at" => $notification->next_attempt_at?->format("Y-m-d H:i:s"), "can_retry" => false]];
        });
    }

    private function owned(int $customerId, ?array $branches): Builder {
        // Both producers persist Subscription::class; never infer ownership from extras or recipient.
        // CAST prevents numeric coercion of malformed morph IDs such as "12suffix".
        $subscriptions = DB::table("subscriptions")->selectRaw("CAST(id AS CHAR)")->where("customer_id", $customerId);
        if($branches !== null) $subscriptions->whereIn("branch_id", $branches);

        return SubscriptionEmail::query()->where("model_type", Subscription::class)->whereRaw("model_id REGEXP '^[1-9][0-9]*$'")->whereIn("model_id", $subscriptions);
    }

    private function customer(int $id): array {
        return Customer::query()->select(["id", "name", "document_number"])->findOrFail($id)->only(["id", "name", "document_number"]);
    }

    private function authorize(User $actor, bool $retry = false): void {
        if(!RolePermissionService::canAccessRoute($actor, $retry ? "customers.retryNotification" : "customers.notifications", $retry ? "PATCH" : "GET")) throw new AuthorizationException;
    }

    private function record(SubscriptionEmail $row, bool $retry): array {
        $result = $row->only(self::COLUMNS);
        foreach(["created_at", "next_attempt_at", "sent_at", "failed_at"] as $field) $result[$field] = $row->getAttribute($field)?->format("Y-m-d H:i:s");
        $result["id"] = (int) $row->id;

        return $result + ["formatted_type" => SubscriptionEmail::getTypes("first", $row->type)["label"] ?? $row->type,
            "formatted_status" => SubscriptionEmail::getStatuses("first", $row->status)["label"] ?? $row->status, "can_retry" => $retry && $row->status === "failed"];
    }
}
