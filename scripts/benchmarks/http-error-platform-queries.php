<?php

declare(strict_types=1);

use App\Models\System\Tenancy\{PlatformUser};
use App\Services\Platform\HttpErrors\{HttpErrorCursor, HttpErrorQueryService};
use App\Services\System\Tenancy\{TenantContext};
use Carbon\{CarbonImmutable};
use Illuminate\Support\Facades\{Crypt, DB};

/** Only invoked by the guarded scale harness, after its owned schemas and normal migrations exist. */
return static function(PDO $inspector, string $tenantUuid, int $rowCount, array $oracle, Closure $stats, Closure $assert): array {

    $service = app(HttpErrorQueryService::class);
    $codec = app(HttpErrorCursor::class);
    $actor = (new PlatformUser)->setRawAttributes(["id" => 1, "status" => "active", "session_version" => 1], true);
    $default = DB::getDefaultConnection();
    $namespace = app(TenantContext::class)->cacheNamespace();
    $connectionConfig = config("database.connections");
    $samples = [];
    $measure = static function(string $name, Closure $query) use (&$samples): array {

        $start = hrtime(true);
        $result = $query();
        $samples[$name][] = (hrtime(true) - $start) / 1000000;

        return $result;

    };

    $ids = static fn(array $response): array => array_column($response["data"], "uuid");
    $base = ["per_page" => 25];

    foreach(range(1, 20) as $_) {

        $first = $measure("first_page", fn() => $service->paginate($actor, $base, $tenantUuid));
        $assert(count($first["data"]) === 25 && $first["context"]["id"] === $tenantUuid, "platform_first_page_or_context_mismatch");
        $second = $measure("next_page", fn() => $service->paginate($actor, $base + ["cursor" => $first["meta"]["next_cursor"]], $tenantUuid));
        $assert(count($second["data"]) === 25 && array_intersect($ids($first), $ids($second)) === [], "platform_next_page_overlap");
        $back = $measure("previous_page", fn() => $service->paginate($actor, $base + ["cursor" => $second["meta"]["previous_cursor"]], $tenantUuid));
        $assert($ids($back) === $ids($first), "platform_previous_page_mismatch");

    }

    // Construct a valid server cursor directly at an owned deep row. Preparation is excluded from latency.
    $boundaryId = (string) max(1, (int) floor($rowCount / 2));
    $boundaryStatement = $inspector->prepare("SELECT id,occurred_at FROM http_exceptions WHERE id=?");
    $boundaryStatement->execute([$boundaryId]);
    $boundary = $boundaryStatement->fetch(PDO::FETCH_ASSOC);
    $assert(is_array($boundary), "platform_deep_boundary_missing");
    $boundary["id"] = (string) $boundary["id"];
    $boundary["occurred_at"] = CarbonImmutable::parse($boundary["occurred_at"], "UTC")->format("Y-m-d H:i:s.u");
    $envelope = json_decode(Crypt::decryptString($first["meta"]["next_cursor"]), true, flags: JSON_THROW_ON_ERROR);
    $deepToken = $codec->encode($envelope["fingerprint"], "records", $envelope["snapshot"], $boundary, "next");

    foreach(range(1, 20) as $_) {

        $deep = $measure("deep_page", fn() => $service->paginate($actor, $base + ["cursor" => $deepToken], $tenantUuid));
        $assert(count($deep["data"]) === 25, "platform_deep_page_size_mismatch");

    }

    $day = CarbonImmutable::parse($first["data"][0]["occurred_at"], "UTC")->setTimezone(config("app.timezone"))->format("Y-m-d");
    $codeFilters = $base + ["code" => 500];
    $dateFilters = $base + ["date_from" => $day, "date_to" => $day];

    foreach(["code_without_dates" => $codeFilters, "date_range" => $dateFilters, "code_and_date" => $codeFilters + $dateFilters] as $name => $filters) {

        foreach(range(1, 20) as $_) {

            $page = $measure($name, fn() => $service->paginate($actor, $filters, $tenantUuid));
            $assert(count($page["data"]) > 0 && count($page["data"]) <= 25, "platform_filtered_page_size_mismatch");

            foreach($page["data"] as $record) {

                if(isset($filters["code"])) $assert($record["status"] === 500, "platform_code_filter_mismatch");
                if(isset($filters["date_from"])) $assert(CarbonImmutable::parse($record["occurred_at"], "UTC")->setTimezone(config("app.timezone"))->format("Y-m-d") === $day, "platform_day_filter_mismatch");

            }

        }

    }

    foreach(array_slice($oracle, 0, 100) as $expected) {

        $found = $measure("uuid_without_dates", fn() => $service->paginate($actor, $base + ["uuid" => $expected["uuid"]], $tenantUuid));
        $assert(count($found["data"]) === 1 && $found["data"][0]["uuid"] === $expected["uuid"] && $found["data"][0]["status"] === (int) $expected["status"], "platform_exact_uuid_mismatch");
        $assert($found["meta"]["next_cursor"] === null && $found["meta"]["previous_cursor"] === null, "platform_exact_uuid_has_extra_pages");
        $detail = $measure("uuid_detail", fn() => $service->find($actor, $expected["uuid"], $tenantUuid));
        $assert($detail["data"]["uuid"] === $expected["uuid"] && isset($detail["data"]["exception_class"]), "platform_detail_mismatch");

    }

    $expected = $oracle[0];
    $mismatch = (int) $expected["status"] === 500 ? 404 : 500;
    $none = $service->paginate($actor, $base + ["uuid" => $expected["uuid"], "code" => $mismatch], $tenantUuid);
    $assert($none["data"] === [], "platform_combined_filter_ignored");
    $central = $service->paginate($actor, $base);
    $assert(count($central["data"]) === 1 && $central["context"]["type"] === "central", "platform_central_crossed_tenant");
    $options = $service->tenantOptions($actor, ["q" => "http-error-bench", "per_page" => 25]);
    $assert(count($options["data"]) === 1 && $options["data"][0]["id"] === $tenantUuid, "platform_tenant_options_mismatch");
    $assert(DB::getDefaultConnection() === $default && app(TenantContext::class)->cacheNamespace() === $namespace && config("database.connections") === $connectionConfig, "platform_reader_changed_application_context");

    $plans = [];
    $plan = static function(string $name, string $sql, array $bindings, string $key) use ($inspector, &$plans, $assert): void {

        $statement = $inspector->prepare("EXPLAIN ".$sql);
        $statement->execute($bindings);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $assert(count($rows) === 1 && ($rows[0]["key"] ?? null) === $key, "platform_query_plan_".$name);
        $plans[$name] = $rows;

    };
    $columns = "id,error_uuid,occurred_at,status,method,route_name,route_template";
    $snapshot = $envelope["snapshot"];
    $from = CarbonImmutable::parse($day, config("app.timezone"))->startOfDay()->utc()->format("Y-m-d H:i:s.u");
    $until = CarbonImmutable::parse($day, config("app.timezone"))->startOfDay()->addDay()->utc()->format("Y-m-d H:i:s.u");
    $plan("code", "SELECT ".$columns." FROM http_exceptions WHERE id<=? AND status=? ORDER BY occurred_at DESC,id DESC LIMIT 26", [$snapshot, 500], "http_exceptions_status_date_idx");
    $plan("date", "SELECT ".$columns." FROM http_exceptions WHERE id<=? AND occurred_at>=? AND occurred_at<? ORDER BY occurred_at DESC,id DESC LIMIT 26", [$snapshot, $from, $until], "http_exceptions_retention_idx");
    $plan("uuid", "SELECT ".$columns." FROM http_exceptions WHERE id<=? AND error_uuid=? ORDER BY occurred_at DESC,id DESC LIMIT 26", [$snapshot, hex2bin(str_replace("-", "", $expected["uuid"]))], "http_exceptions_uuid_unique");
    $plan("deep", "SELECT ".$columns." FROM http_exceptions WHERE id<=? AND (occurred_at<? OR (occurred_at=? AND id<?)) ORDER BY occurred_at DESC,id DESC LIMIT 26", [$snapshot, $boundary["occurred_at"], $boundary["occurred_at"], $boundary["id"]], "http_exceptions_retention_idx");

    return [
        "rows_before_probes" => $rowCount, "method" => "Actual Platform query service with independent PDOs, registry and cursor validation; excludes HTTP/session/render/network. No OFFSET or COUNT in product queries. Mixed/warm cache after ingest and verification.",
        "actor" => "Synthetic active PlatformUser; real middleware permissions are verified separately by HTTP feature tests.",
        "deep_boundary" => ["owned_physical_id" => $boundaryId, "preparation" => "One exact PK oracle lookup, excluded from timing; authenticated server cursor built through the product codec. Not a traversal benchmark."],
        "latency" => array_map($stats, $samples), "plans" => $plans,
        "forward_backward_match" => true, "exact_uuid_and_combined_filters_match" => true,
        "central_and_tenant_separate" => true, "application_context_unchanged" => true,
    ];

};
