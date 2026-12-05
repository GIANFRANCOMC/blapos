<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Models\System\Organizations\{User};
use Carbon\{CarbonImmutable};
use Closure;
use Illuminate\Database\Query\{Builder};
use Illuminate\Support\Facades\{DB};

/** Bounded, count-free pages shared by the two read-only customer sections. */
final class CustomerRelatedPage {
    public static function customer(int $id): array {
        $customer = DB::table("customers")->select(["id", "name", "document_number", "identity_document_type_id"])->find($id);
        abort_if($customer === null, 404);

        return ["id" => (int) $customer->id, "name" => $customer->name, "document_number" => $customer->document_number,
            "identity_document_type_id" => (int) $customer->identity_document_type_id];
    }

    public static function identity(array $customer): array {
        return array_intersect_key($customer, array_flip(["id", "name", "document_number"]));
    }

    public static function filters(array $input): array {
        return ["status" => $input["status"] ?? "all", "type" => $input["type"] ?? "all", "branch_id" => isset($input["branch_id"]) ? (int) $input["branch_id"] : null,
            "start_date" => $input["start_date"] ?? null, "end_date" => $input["end_date"] ?? null]
            + (($input["sort_direction"] ?? null) === "asc" ? ["sort_direction" => "asc"] : []);
    }

    public static function constrain(Builder $query, string $table, int $customerId, ?array $branches, array $filters = []): Builder {
        $query->where($table.".customer_id", $customerId);
        if($branches !== null) $query->whereIn($table.".branch_id", $branches);
        if(isset($filters["branch_id"])) $query->where($table.".branch_id", $filters["branch_id"]);
        if(($filters["status"] ?? "all") !== "all") $query->where($table.".status", $filters["status"]);
        if(($filters["type"] ?? "all") !== "all") $query->where($table.".type", $filters["type"]);
        if(isset($filters["start_date"])) $query->where($table.".created_at", ">=", $filters["start_date"]." 00:00:00");
        if(isset($filters["end_date"])) $query->where($table.".created_at", "<", CarbonImmutable::createFromFormat("!Y-m-d", $filters["end_date"])->addDay()->toDateString()." 00:00:00");

        return $query;
    }

    public static function make(Builder $query, string $table, string $resource, int $customerId, array $filters, User $actor, ?array $branches, ?string $token, Closure $present): array {
        $context = CustomerRelatedCursor::context($resource, $customerId, (int) $actor->id, (int) $actor->session_version, $filters, $branches);
        $cursor = CustomerRelatedCursor::decode($token, $context);
        $ascending = ($filters["sort_direction"] ?? null) === "asc";
        $readAscending = $ascending !== $cursor["previous"];
        if($cursor["id"] !== null) $query->where($table.".id", $readAscending ? ">" : "<", $cursor["id"]);
        $records = $query->orderBy($table.".id", $readAscending ? "asc" : "desc")->limit(11)->get();
        $more = $records->count() > 10;
        $records = $records->take(10)->values();
        if($cursor["previous"]) $records = $records->reverse()->values();
        $hasNext = $cursor["previous"] ? $records->isNotEmpty() : $more;
        $hasPrevious = $cursor["previous"] ? $more : $cursor["id"] !== null && $records->isNotEmpty();
        $next = $hasNext ? CustomerRelatedCursor::encode($records->last(), $context, $cursor["expires"], false) : null;
        $previous = $hasPrevious ? CustomerRelatedCursor::encode($records->first(), $context, $cursor["expires"], true) : null;
        $url = static fn(?string $value) => $value === null ? null : route("customers.".$resource, ["id" => $customerId])."?".http_build_query(array_filter($filters, static fn($filter) => $filter !== null) + ["per_page" => 10, "cursor" => $value], "", "&", PHP_QUERY_RFC3986);

        return ["pagination_type" => "cursor", "data" => $records->map($present)->all(), "per_page" => 10, "count" => $records->count(),
            "next_cursor" => $next, "prev_cursor" => $previous, "next_page_url" => $url($next), "prev_page_url" => $url($previous),
            "has_next_page" => $hasNext, "has_previous_page" => $hasPrevious];
    }
}
