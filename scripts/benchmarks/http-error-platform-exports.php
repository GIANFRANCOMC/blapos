<?php

declare(strict_types=1);

use App\Models\System\Tenancy\{HttpErrorExport};
use App\Models\System\Tenancy\{PlatformUser};
use App\Services\Platform\HttpErrors\{HttpErrorCsvFile, HttpErrorExportService};
use App\Services\System\Tenancy\{TenantContext};
use Carbon\{CarbonImmutable};
use Illuminate\Support\Facades\{DB};

/** Invoked only inside the nonce-guarded harness, against its newly created schemas. */
return static function(PDO $inspector, string $tenantUuid, int $rowCount, array $oracle, string $directory, Closure $stats, Closure $assert): array {

    config(["http-error-exports.path" => $directory]);
    $actor = PlatformUser::query()->create(["name" => "CSV scale fixture", "email" => "csv-scale@example.test",
        "password" => "unused-local-fixture", "status" => "active", "session_version" => 1]);
    $service = app(HttpErrorExportService::class);
    $files = app(HttpErrorCsvFile::class);
    $default = DB::getDefaultConnection();
    $namespace = app(TenantContext::class)->cacheNamespace();
    $connections = config("database.connections");
    $results = [];
    $memoryBefore = memory_get_usage(true);
    $peakObserved = $memoryBefore;
    $processPeakBefore = memory_get_peak_usage(true);
    $canResetPeak = function_exists("memory_reset_peak_usage");
    if($canResetPeak) {

        memory_reset_peak_usage();

    }

    $run = static function(string $name, array $filters, ?string $tenant, array $expected) use ($service, $files, $actor, $stats, $assert, &$peakObserved, &$results): array {

        $start = hrtime(true);
        $created = $service->create($actor, $filters, $tenant);
        $createMs = (hrtime(true) - $start) / 1_000_000;
        $assert($created["duplicate"] === false && $created["data"]["status"] === "queued", "export_create_".$name);
        $job = $created["data"];
        $samples = [];
        $rowsLast = 0;
        $maximumRowsPerAdvance = 0;
        $deadline = hrtime(true) + 1_800_000_000_000;

        while(in_array($job["status"], ["queued", "processing"], true)) {

            $assert(hrtime(true) < $deadline && count($samples) < 100000, "export_did_not_finish_".$name);
            $tick = hrtime(true);
            $job = $service->advance($actor, $job["id"])["data"];
            $samples[] = (hrtime(true) - $tick) / 1_000_000;
            $peakObserved = max($peakObserved, memory_get_usage(true));
            $assert($job["rows"] >= $rowsLast, "export_progress_regressed_".$name);
            $maximumRowsPerAdvance = max($maximumRowsPerAdvance, $job["rows"] - $rowsLast);
            $rowsLast = $job["rows"];
            $assert(strlen(json_encode($job, JSON_THROW_ON_ERROR)) < 4096, "export_progress_response_unbounded");
            $assert($job["status"] === "ready" || $job["download_url"] === null, "export_partial_download");
            if(count($samples) % 20 === 0 || $job["status"] === "ready") {

                fwrite(STDOUT, "CSV ".$name.": ".$job["rows"]." rows, ".$job["status"]."; ".round((hrtime(true) - $start) / 1_000_000_000, 2)."s\n");

            }

        }

        $assert($job["status"] === "ready" && $job["rows"] === $expected["rows"] && $job["context"]["id"] === $tenant, "export_result_".$name);
        $path = $files->path($job["id"], true);
        clearstatcache(true, $path);
        $assert(is_file($path) && filesize($path) === $job["bytes"], "export_file_size_".$name);
        $response = $service->download($actor, $job["id"]);
        $assert($response->getFile()->getPathname() === $path && str_contains((string) $response->headers->get("Cache-Control"), "private")
            && str_contains((string) $response->headers->get("Cache-Control"), "no-store"), "export_download_not_private");
        $results[$name] = ["rows" => $job["rows"], "bytes" => $job["bytes"], "create_ms" => round($createMs, 6),
            "preparation_seconds" => round((hrtime(true) - $start) / 1_000_000_000, 6), "advance" => $stats($samples),
            "maximum_rows_per_advance" => $maximumRowsPerAdvance, "sha256" => hash_file("sha256", $path)];

        return ["job" => $job, "path" => $path];

    };

    $all = $run("all_tenant_rows", [], $tenantUuid, ["rows" => $rowCount]);
    // The independent SQL oracle is unbuffered. Compare one CSV row to one SQL row, never materialize either dataset.
    $inspector->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $statement = null;
    $stream = null;
    $verified = 0;
    $verifyStart = hrtime(true);

    try {

        $statement = $inspector->query("SELECT HEX(error_uuid) AS uuid,status,occurred_at,method,route_name,route_template,exception_class,source_file,source_line FROM http_exceptions ORDER BY occurred_at DESC,id DESC");
        $stream = fopen($all["path"], "rb");
        $assert(is_resource($stream) && fread($stream, 3) === "\xEF\xBB\xBF", "export_missing_utf8_bom");
        $assert(fgetcsv($stream, 0, ";", '"', "") === HttpErrorCsvFile::HEADERS, "export_headers_mismatch");

        while(($csv = fgetcsv($stream, 0, ";", '"', "")) !== false) {

            $source = $statement->fetch(PDO::FETCH_ASSOC);
            $assert(is_array($source) && count($csv) === 11, "export_extra_or_malformed_row");
            $hex = strtolower($source["uuid"]);
            $uuid = substr($hex, 0, 8)."-".substr($hex, 8, 4)."-".substr($hex, 12, 4)."-".substr($hex, 16, 4)."-".substr($hex, 20);
            $utc = new DateTimeImmutable($source["occurred_at"], new DateTimeZone("UTC"));
            $expected = [$tenantUuid, $uuid, (string) $source["status"], $utc->format("Y-m-d H:i:s.u")." UTC",
                $utc->setTimezone(new DateTimeZone("America/Lima"))->format("Y-m-d H:i:s.u")." America/Lima"];
            foreach(["method", "route_name", "route_template", "exception_class", "source_file", "source_line"] as $column) {

                $expected[] = $source[$column] === null ? "" : (string) $source[$column];

            }
            $assert($csv === $expected, "export_row_mismatch_".$verified);
            $verified++;
            if($verified % 1000 === 0) {

                $peakObserved = max($peakObserved, memory_get_usage(true));

            }

        }
        $assert($statement->fetch(PDO::FETCH_ASSOC) === false && $verified === $rowCount, "export_missing_rows");

    }finally {

        if(is_resource($stream)) {

            fclose($stream);

        }

        if($statement !== null) {

            $statement->closeCursor();

        }
        $inspector->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);

    }

    $results["all_tenant_rows"] += ["stream_verified_rows" => $verified, "verification_seconds" => round((hrtime(true) - $verifyStart) / 1_000_000_000, 6), "all_columns_and_order_match_independent_unbuffered_sql" => true];

    $verifySmall = static function(array $export, Closure $matches) use ($assert): int {

        $stream = fopen($export["path"], "rb");
        $assert(is_resource($stream), "export_small_open");
        $count = 0;
        try {

            fread($stream, 3);
            fgetcsv($stream, 0, ";", '"', "");
            while(($row = fgetcsv($stream, 0, ";", '"', "")) !== false) {

                $assert($matches($row), "export_filter_mismatch");
                $count++;

            }

        }finally {

            fclose($stream);

        }

        $assert($count === $export["job"]["rows"], "export_filtered_row_count");

        return $count;

    };

    $countCode = (int) $inspector->query("SELECT COUNT(*) FROM http_exceptions WHERE status=500")->fetchColumn();
    $code = $run("code_without_dates", ["code" => 500], $tenantUuid, ["rows" => $countCode]);
    $verifySmall($code, static fn(array $row): bool => $row[0] === $tenantUuid && $row[2] === "500");
    $sample = $oracle[0];
    $uuid = $run("exact_uuid", ["uuid" => $sample["uuid"]], $tenantUuid, ["rows" => 1]);
    $verifySmall($uuid, static fn(array $row): bool => $row[0] === $tenantUuid && $row[1] === $sample["uuid"] && (int) $row[2] === (int) $sample["status"]);
    $otherCode = (int) $sample["status"] === 500 ? 404 : 500;
    $empty = $run("intersected_no_match", ["uuid" => $sample["uuid"], "code" => $otherCode], $tenantUuid, ["rows" => 0]);
    $verifySmall($empty, static fn(): bool => false);
    $day = CarbonImmutable::parse($sample["occurred_at"] ?? gmdate("Y-m-d H:i:s"), "UTC")->setTimezone("America/Lima")->format("Y-m-d");
    // Resolve the day from the exact exported row instead of depending on optional seed-oracle metadata.
    $verifySmall($uuid, static function(array $row) use (&$day): bool {

        $day = substr($row[4], 0, 10);

        return true;

    });
    $from = CarbonImmutable::parse($day, "America/Lima")->startOfDay()->utc()->format("Y-m-d H:i:s.u");
    $until = CarbonImmutable::parse($day, "America/Lima")->startOfDay()->addDay()->utc()->format("Y-m-d H:i:s.u");
    $counter = $inspector->prepare("SELECT COUNT(*) FROM http_exceptions WHERE status=500 AND occurred_at>=? AND occurred_at<?");
    $counter->execute([$from, $until]);
    $dated = $run("code_and_local_day", ["code" => 500, "date_from" => $day, "date_to" => $day], $tenantUuid, ["rows" => (int) $counter->fetchColumn()]);
    $counter->closeCursor();
    $verifySmall($dated, static fn(array $row): bool => $row[0] === $tenantUuid && $row[2] === "500" && substr($row[4], 0, 10) === $day);
    $central = $run("central_separate", [], null, ["rows" => 1]);
    $verifySmall($central, static fn(array $row): bool => $row[0] === "central");

    $assert(DB::getDefaultConnection() === $default && app(TenantContext::class)->cacheNamespace() === $namespace && config("database.connections") === $connections, "export_changed_application_context");
    $memoryPeak = memory_get_peak_usage(true);
    $assert(max($memoryPeak, $peakObserved) - $memoryBefore < 64 * 1024 * 1024, "export_memory_growth_exceeded_64mib");
    $ids = HttpErrorExport::query()->where("actor_id", $actor->id)->pluck("id");
    HttpErrorExport::query()->where("actor_id", $actor->id)->update(["expires_at" => CarbonImmutable::now("UTC")->subMinute()->format("Y-m-d H:i:s.u")]);
    $pruned = $service->prune();
    $assert($pruned === count($ids) && HttpErrorExport::query()->where("actor_id", $actor->id)->count() === 0, "export_metadata_cleanup");
    foreach($ids as $id) {

        $assert(!is_file($files->path($id)) && !is_file($files->path($id, true)), "export_file_cleanup");

    }

    return ["method" => "Actual durable export service and private CSV files; immediate consecutive advance calls, not HTTP polling/network/download throughput. Complete CSV is parsed row-by-row against an independent unbuffered SQL oracle. Product chunk size and cooperative time budget unchanged.",
        "source_rows" => $rowCount, "cases" => $results, "chunk_size" => config("http-error-exports.chunk_size"),
        "advance_budget_ms" => config("http-error-exports.advance_milliseconds"), "memory" => ["before_bytes" => $memoryBefore,
            "observed_peak_bytes" => $peakObserved, "process_peak_before_bytes" => $processPeakBefore, "process_peak_after_bytes" => $memoryPeak,
            "peak_counter_reset_supported" => $canResetPeak, "peak_growth_bytes" => max(0, max($memoryPeak, $peakObserved) - $memoryBefore),
            "note" => "PHP8.1 has no peak reset: process peak includes earlier ingest/probes. Both observed samples and whole-process peak are reported."],
        "all_rows_and_filters_match" => true, "central_tenant_separate" => true, "application_context_unchanged" => true,
        "owned_export_metadata_and_files_pruned" => true];

};
