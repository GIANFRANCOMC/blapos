<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Helpers\System\{Numbers};
use App\Models\System\Customers\{Attendance, Customer, Subscription};
use App\Models\System\Organizations\{User};
use App\Models\System\Sales\{SaleHeader};
use App\Services\System\Organizations\{AccessScopeService};
use Brick\Math\{BigDecimal, RoundingMode};
use Carbon\{CarbonImmutable};
use Illuminate\Database\Query\{Builder};
use Illuminate\Support\Facades\{DB};
use Illuminate\Support\{Collection};
use Illuminate\Validation\{ValidationException};

/** Read-only customer activity. Pages are bounded; full-period aggregates are explicitly requested. */
final class CustomerHistoryService {

    public const TYPES = ["all", "sales", "subscriptions", "attendances"];
    public const PERIODS = ["last_1_days", "last_7_days", "last_14_days", "last_21_days", "last_30_days", "last_1_months", "last_3_months", "last_6_months", "last_9_months", "last_12_months", "this_year", "custom"];
    private const SOURCES = ["sales" => ["sales_header", "holder_id", 3], "subscriptions" => ["subscriptions", "customer_id", 2], "attendances" => ["attendances", "customer_id", 1]];
    private const SIZE = 10;

    public function page(int $customerId, array $input, User $actor): array {

        $customer = $this->customer($customerId);
        $filters = $this->filters($input);
        $branches = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);
        $context = CustomerHistoryCursor::context($customerId, (int) $actor->id, (int) $actor->session_version, $filters, $branches);
        $decoded = CustomerHistoryCursor::decode($input["cursor"] ?? null, $context);
        $ascending = ($filters["sort_direction"] ?? null) === "asc";
        $direction = $ascending !== $decoded["previous"] ? "asc" : "desc";
        $records = $branches === [] ? collect() : $this->window($customerId, $filters, $branches, $direction, $decoded["boundary"]);
        $more = $records->count() > self::SIZE;
        $records = $records->take(self::SIZE)->values();
        if($decoded["previous"]) $records = $records->reverse()->values();
        $hasNext = $decoded["previous"] ? $records->isNotEmpty() : $more;
        $hasPrevious = $decoded["previous"] ? $more : $decoded["boundary"] !== null && $records->isNotEmpty();
        $next = $hasNext && $records->isNotEmpty() ? CustomerHistoryCursor::encode($records->last(), $context, $decoded["expires"], false) : null;
        $previous = $hasPrevious && $records->isNotEmpty() ? CustomerHistoryCursor::encode($records->first(), $context, $decoded["expires"], true) : null;
        $url = fn(?string $cursor) => $cursor === null ? null : route("customers.history", ["id" => $customerId])."?".http_build_query($this->queryFilters($filters) + ["cursor" => $cursor], "", "&", PHP_QUERY_RFC3986);

        return $this->envelope($customer, $filters) + ["page" => [
            "pagination_type" => "cursor", "data" => $records->map(fn($row) => $this->event($row))->all(),
            "per_page" => self::SIZE, "count" => $records->count(), "next_cursor" => $next, "prev_cursor" => $previous,
            "next_page_url" => $url($next), "prev_page_url" => $url($previous), "has_next_page" => $hasNext, "has_previous_page" => $hasPrevious,
        ]];

    }

    public function summary(int $customerId, array $input, User $actor): array {

        $customer = $this->customer($customerId);
        $filters = $this->filters($input);
        $branches = AccessScopeService::allowedIds($actor, AccessScopeService::BRANCH);
        $summary = [
            "sales_count" => 0, "active_sales_count" => 0, "active_sales_amounts" => [], "canceled_sales_amounts" => [],
            "most_frequent_sales_branch" => null, "active_subscriptions" => 0, "attendances" => 0,
            "attendance_count" => 0, "attendance_hours" => Numbers::storage(0), "attendance_average_hours" => Numbers::storage(0),
        ];
        if($branches !== []) {
            if(in_array($filters["type"], ["all", "sales"], true)) $summary = array_replace($summary, $this->salesSummary($customerId, $filters, $branches));
            if(in_array($filters["type"], ["all", "subscriptions"], true)) $summary["active_subscriptions"] = $this->base("subscriptions", $customerId, $filters, $branches)->where("subscriptions.status", "active")->count();
            if(in_array($filters["type"], ["all", "attendances"], true)) $summary = array_replace($summary, $this->attendanceSummary($customerId, $filters, $branches));
        }
        // Current validity is deliberately independent from the selected creation period, but never from branch scope.
        $current = $branches === [] ? collect() : $this->currentMemberships($customerId, $branches);
        $summary["subscription_end_dates"] = $current->map(static fn($row) => [
            "branch_id" => (int) $row->branch_id, "branch" => ["id" => (int) $row->branch_id, "name" => $row->branch_name, "address" => $row->branch_address],
            "end_date" => $row->max_end_date, "max_end_date" => $row->max_end_date,
        ])->all();

        return $this->envelope($customer, $filters) + ["summary" => $summary];

    }

    private function customer(int $id): array {

        $customer = Customer::query()->select(["id", "name", "document_number", "identity_document_type_id", "status"])
            ->with("identityDocumentType:id,name,code")->findOrFail($id);
        $document = $customer->identityDocumentType;

        return ["id" => (int) $customer->id, "name" => $customer->name, "document_number" => $customer->document_number,
            "status" => $customer->status, "formatted_status" => Customer::getStatuses("first", $customer->status)["label"] ?? "",
            "identity_document_type" => $document === null ? null : ["id" => (int) $document->id, "name" => $document->name, "code" => $document->code]];

    }

    private function filters(array $input): array {

        $period = $input["period_type"] ?? "last_3_months";
        $type = $input["type"] ?? "all";
        if(!in_array($period, self::PERIODS, true)) throw ValidationException::withMessages(["period_type" => ["Selecciona un periodo válido."]]);
        if(!in_array($type, self::TYPES, true)) throw ValidationException::withMessages(["type" => ["Selecciona un tipo de actividad válido."]]);
        $now = CarbonImmutable::now();
        if($period === "custom") {
            foreach(["start_date", "end_date"] as $field) {
                $date = $input[$field] ?? null;
                if(!is_string($date) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) throw ValidationException::withMessages([$field => ["Selecciona una fecha válida."]]);
            }
            $from = CarbonImmutable::parse($input["start_date"])->startOfDay();
            $to = CarbonImmutable::parse($input["end_date"])->endOfDay();
            if($from->greaterThan($to)) throw ValidationException::withMessages(["end_date" => ["La fecha final no puede ser anterior a la inicial."]]);
        } else {
            $to = $now->endOfDay();
            if($period === "this_year") $from = $now->startOfYear();
            else {
                preg_match('/\Alast_([0-9]+)_(days|months)\z/D', $period, $parts);
                $from = ($parts[2] === "days" ? $now->subDays((int) $parts[1]) : $now->subMonths((int) $parts[1]))->startOfDay();
            }
        }

        return ["type" => $type, "period_type" => $period, "from" => $from->format("Y-m-d H:i:s"), "to" => $to->format("Y-m-d H:i:s")]
            + (($input["sort_direction"] ?? null) === "asc" ? ["sort_direction" => "asc"] : []);

    }

    private function envelope(array $customer, array $filters): array {

        return ["customer" => $customer, "type" => $filters["type"], "available_types" => ["sales", "subscriptions", "attendances"],
            "range" => ["period_type" => $filters["period_type"], "from" => $filters["from"], "to" => $filters["to"]]];

    }

    private function queryFilters(array $filters): array {

        $query = ["type" => $filters["type"], "period_type" => $filters["period_type"], "per_page" => self::SIZE];
        if($filters["period_type"] === "custom") $query += ["start_date" => substr($filters["from"], 0, 10), "end_date" => substr($filters["to"], 0, 10)];

        return $query + array_intersect_key($filters, ["sort_direction" => true]);

    }

    private function base(string $type, int $customerId, array $filters, ?array $branches): Builder {

        [$table, $holder] = self::SOURCES[$type];
        $query = DB::table($table)->where($table.".".$holder, $customerId)->whereBetween($table.".created_at", [$filters["from"], $filters["to"]]);
        if($branches !== null) {
            if($type === "sales") $query->whereIn("sales_header.serie_id", DB::table("series")->select("id")->whereIn("branch_id", $branches));
            else $query->whereIn($table.".branch_id", $branches);
        }

        return $query;

    }

    private function window(int $customerId, array $filters, ?array $branches, string $direction, ?array $boundary): Collection {

        $types = $filters["type"] === "all" ? array_keys(self::SOURCES) : [$filters["type"]];
        $union = null;
        foreach($types as $type) {
            [$table, , $rank] = self::SOURCES[$type];
            $source = $this->projection($this->base($type, $customerId, $filters, $branches), $type);
            $this->boundary($source, $table, $rank, $direction, $boundary);
            $source->orderBy($table.".created_at", $direction)->orderBy($table.".id", $direction)->limit(self::SIZE + 1);
            $bounded = DB::query()->fromSub($source, "history_".$type)->select($this->columns());
            $union === null ? $union = $bounded : $union->unionAll($bounded);
        }

        return DB::query()->fromSub($union, "history_events")->select($this->columns())
            ->orderBy("created_at", $direction)->orderBy("source_rank", $direction)->orderBy("id", $direction)->limit(self::SIZE + 1)->get();

    }

    private function columns(): array {

        return ["id", "created_at", "source_rank", "branch_id", "branch_name", "branch_address", "status", "serie_id", "serie_code", "serie_number", "sequential", "document_type_id", "document_type_name", "currency_id", "currency_code", "currency_sign", "total", "issue_date", "start_date", "end_date", "duration_type", "duration_value", "source_type"];

    }

    private function projection(Builder $query, string $type): Builder {

        [$table, , $rank] = self::SOURCES[$type];
        $projection = ["id" => $table.".id", "created_at" => $table.".created_at", "source_rank" => (string) $rank, "status" => $table.".status"];
        if($type === "sales") {
            $query->join("series", "series.id", "=", "sales_header.serie_id")->leftJoin("branches", "branches.id", "=", "series.branch_id")
                ->leftJoin("document_types", "document_types.id", "=", "series.document_type_id")->leftJoin("currencies", "currencies.id", "=", "sales_header.currency_id");
            $projection += ["branch_id" => "series.branch_id", "serie_id" => "series.id", "serie_code" => "series.code", "serie_number" => "series.number", "sequential" => "sales_header.sequential", "document_type_id" => "document_types.id", "document_type_name" => "document_types.name", "currency_id" => "currencies.id", "currency_code" => "currencies.code", "currency_sign" => "currencies.sign", "total" => "sales_header.total", "issue_date" => "sales_header.issue_date"];
        } else {
            $query->leftJoin("branches", "branches.id", "=", $table.".branch_id");
            $projection += ["branch_id" => $table.".branch_id", "start_date" => $table.".start_date", "end_date" => $table.".end_date", "source_type" => $table.".type"];
            if($type === "subscriptions") $projection += ["duration_type" => "subscriptions.duration_type", "duration_value" => "subscriptions.duration_value"];
        }
        $projection += ["branch_name" => "branches.name", "branch_address" => "branches.address"];
        foreach($this->columns() as $column) $query->selectRaw(($projection[$column] ?? "NULL")." AS ".$column);

        return $query;

    }

    private function boundary(Builder $query, string $table, int $rank, string $direction, ?array $boundary): void {

        if($boundary === null) return;
        $operator = $direction === "desc" ? "<" : ">";
        $sameDateBefore = $direction === "desc" ? $rank < $boundary["source_rank"] : $rank > $boundary["source_rank"];
        $query->where(function(Builder $where) use ($table, $rank, $boundary, $operator, $sameDateBefore): void {
            $where->where($table.".created_at", $operator, $boundary["created_at"]);
            if($sameDateBefore) $where->orWhere($table.".created_at", $boundary["created_at"]);
            elseif($rank === $boundary["source_rank"]) $where->orWhere(fn(Builder $same) => $same->where($table.".created_at", $boundary["created_at"])->where($table.".id", $operator, $boundary["id"]));
        });

    }

    private function event(object $row): array {

        $type = [3 => "sales", 2 => "subscriptions", 1 => "attendances"][(int) $row->source_rank];
        $statuses = match($type) {
            "sales" => SaleHeader::getStatuses(), "subscriptions" => Subscription::getStatuses(), default => Attendance::getStatuses()
        };
        $event = ["id" => (int) $row->id, "type" => $type, "created_at" => $row->created_at, "branch" => ["id" => (int) $row->branch_id, "name" => $row->branch_name, "address" => $row->branch_address],
            "status" => $row->status, "formatted_status" => array_column($statuses, "label", "code")[$row->status] ?? $row->status];
        if($type === "sales") return $event + [
        "serie_sequential" => $row->serie_code.$row->serie_number."-".str_pad((string) $row->sequential, 8, "0", STR_PAD_LEFT), "issue_date" => $row->issue_date,
        "document_type" => ["id" => (int) $row->document_type_id, "name" => $row->document_type_name],
        "currency" => ["id" => (int) $row->currency_id, "code" => $row->currency_code, "sign" => $row->currency_sign], "total" => Numbers::storage($row->total),
        ];
        $event += ["start_date" => $row->start_date, "end_date" => $row->end_date, "source_type" => $row->source_type];
        if($type === "attendances") {
            $seconds = $row->start_date === null || $row->end_date === null ? 0 : abs(CarbonImmutable::parse($row->end_date)->getTimestamp() - CarbonImmutable::parse($row->start_date)->getTimestamp());

            return $event + ["worked_hours" => $this->hours((string) $seconds)];
        }
        $duration = Subscription::getDurationTypes("first", $row->duration_type);
        $days = $row->end_date === null ? null : CarbonImmutable::now()->startOfDay()->diffInDays(CarbonImmutable::parse($row->end_date)->startOfDay(), false);
        $remaining = $days === null ? "" : ($days < 0 ? "Venció hace ".abs($days).(abs($days) === 1 ? " día" : " días") : ($days === 0 ? "Vence hoy" : ($days === 1 ? "Falta 1 día" : "Faltan {$days} días")));

        return $event + ["formatted_duration" => $row->duration_type === null || $row->duration_value === null ? "" : $row->duration_value." ".($duration[(int) $row->duration_value === 1 ? "label" : "plural"] ?? ""), "remaining_days" => $days, "remaining_time_label" => $remaining];

    }

    private function salesSummary(int $customerId, array $filters, ?array $branches): array {

        $base = $this->base("sales", $customerId, $filters, $branches);
        $counts = (clone $base)->selectRaw("COUNT(*) AS total, COALESCE(SUM(sales_header.status = 'active'),0) AS active")->first();
        $amounts = (clone $base)->leftJoin("currencies", "currencies.id", "=", "sales_header.currency_id")
            ->whereIn("sales_header.status", ["active", "canceled"])
            ->select(["sales_header.status", "sales_header.currency_id", "currencies.code", "currencies.sign"])->selectRaw("SUM(sales_header.total) AS amount")
            ->groupBy("sales_header.status", "sales_header.currency_id", "currencies.code", "currencies.sign")->orderBy("currencies.code")->get();
        $mapAmounts = static fn(string $status) => $amounts->where("status", $status)->map(static fn($row) => ["currency_id" => (int) $row->currency_id, "code" => $row->code, "sign" => $row->sign, "total" => Numbers::storage($row->amount)])->values()->all();
        $frequent = (clone $base)->join("series", "series.id", "=", "sales_header.serie_id")->join("branches", "branches.id", "=", "series.branch_id")
            ->where("sales_header.status", "active")->select(["branches.id", "branches.name"])->selectRaw("COUNT(*) AS visits")
            ->groupBy("branches.id", "branches.name")->orderByDesc("visits")->orderBy("branches.id")->first();

        return ["sales_count" => (int) $counts->total, "active_sales_count" => (int) $counts->active, "active_sales_amounts" => $mapAmounts("active"), "canceled_sales_amounts" => $mapAmounts("canceled"),
            "most_frequent_sales_branch" => $frequent === null ? null : ["id" => (int) $frequent->id, "name" => $frequent->name, "count" => (int) $frequent->visits]];

    }

    private function attendanceSummary(int $customerId, array $filters, ?array $branches): array {

        $row = $this->base("attendances", $customerId, $filters, $branches)
            ->whereNotIn("attendances.status", ["inactive", "canceled"])
            ->selectRaw("COUNT(*) AS visits, COALESCE(SUM(attendances.status IN ('active','finalized')),0) AS completed, COALESCE(SUM(CASE WHEN start_date IS NOT NULL AND end_date IS NOT NULL THEN ABS(TIMESTAMPDIFF(SECOND,start_date,end_date)) ELSE 0 END),0) AS seconds")->first();

        return ["attendances" => (int) $row->completed, "attendance_count" => (int) $row->visits, "attendance_hours" => $this->hours((string) $row->seconds), "attendance_average_hours" => $this->hours((string) $row->seconds, max(1, (int) $row->visits))];

    }

    private function hours(string $seconds, int $count = 1): string {

        return (string) BigDecimal::of($seconds)->dividedBy(BigDecimal::of(3600)->multipliedBy($count), Numbers::decimalPrecision(), RoundingMode::HALF_UP);

    }

    private function currentMemberships(int $customerId, ?array $branches): Collection {

        return DB::table("subscriptions")->join("branches", "branches.id", "=", "subscriptions.branch_id")
            ->where("subscriptions.customer_id", $customerId)->where("subscriptions.status", "active")
            ->when($branches !== null, fn(Builder $query) => $query->whereIn("subscriptions.branch_id", $branches))
            ->where("subscriptions.start_date", "<=", now())->where("subscriptions.end_date", ">=", now())
            ->select(["subscriptions.branch_id", "branches.name AS branch_name", "branches.address AS branch_address"])->selectRaw("MAX(subscriptions.end_date) AS max_end_date")
            ->groupBy("subscriptions.branch_id", "branches.name", "branches.address")->orderBy("subscriptions.branch_id")->get();

    }

}
