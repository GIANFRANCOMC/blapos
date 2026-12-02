<?php

declare(strict_types=1);

/** Opt-in, owned local MySQL benchmark. No existing database is ever migrated, seeded or dropped. */
use App\Exceptions\{ErrorReference};
use App\Services\Security\HttpErrors\{HttpErrorDatabaseWriter, HttpErrorDestination, HttpErrorPersistenceService, HttpErrorSpool};
use App\Services\Security\{ErrorReferenceService};
use Illuminate\Contracts\Console\{Kernel};
use Illuminate\Http\{Request};
use Illuminate\Log\{Logger};
use Illuminate\Routing\{Route};
use Illuminate\Support\Facades\{Artisan, DB, Log};
use Illuminate\Support\{Str};
use Monolog\Handler\{StreamHandler};
use Monolog\{Logger as MonologLogger};
use Symfony\Component\HttpFoundation\{Response};

$options = getopt("", ["run", "rows:", "capture-rows:", "capture-window:", "report:", "cleanup-only:", "platform-queries", "platform-exports"]);
$root = dirname(__DIR__, 2);
$storage = realpath($root."/storage/app");
$databasePattern = "/^blapos_testing_http_errors_[0-9]{14}_[a-f0-9]{8}\$/D";

if(PHP_SAPI !== "cli" || !isset($options["run"]) || $storage === false || is_file($root."/bootstrap/cache/config.php")) {

    fwrite(STDERR, "Use --run from CLI with uncached configuration. Creates only a new owned loopback testing database.\n");
    exit(1);

}

$rowsOption = (string) ($options["rows"] ?? "1000000");

$windowOption = (string) ($options["capture-window"] ?? "8000");
$captureOption = (string) ($options["capture-rows"] ?? "1000");

if(!ctype_digit($rowsOption) || !ctype_digit($windowOption) || !ctype_digit($captureOption) || (int) $rowsOption < 1000 || (int) $rowsOption > 2000000 || (int) $captureOption < 1000 || (int) $captureOption > (int) $rowsOption || (int) $windowOption < 100 || (int) $windowOption > 16000) {

    fwrite(STDERR, "Rows1000–2000000, capture-rows1000–rows, capture-window100–16000 required. No database was connected.\n");
    exit(1);

}
$rows = (int) $rowsOption;

$captureRows = (int) $captureOption;

$window = (int) $windowOption;
$database = "blapos_testing_http_errors_".gmdate("YmdHis")."_".bin2hex(random_bytes(4));
$manifestPath = $storage."/".$database."-manifest.json";
$reportPath = (string) ($options["report"] ?? $storage."/".$database."-report.json");

if(realpath(dirname($reportPath)) !== $storage || !str_ends_with($reportPath, ".json") || file_exists($reportPath) || is_link($reportPath) || file_exists($reportPath.".tmp") || is_link($reportPath.".tmp")) {

    fwrite(STDERR, "Use a new JSON report directly under storage/app. No database was connected.\n");
    exit(1);

}

if(isset($options["cleanup-only"])) {

    $manifestPath = (string) $options["cleanup-only"];

    if(realpath(dirname($manifestPath)) !== $storage || !is_file($manifestPath) || is_link($manifestPath) || !preg_match("/^blapos_testing_http_errors_[0-9]{14}_[a-f0-9]{8}-manifest\\.json\$/D", basename($manifestPath))) {

        fwrite(STDERR, "Cleanup requires an existing ownership manifest directly under storage/app. No database was connected.\n");
        exit(1);

    }

}

foreach(["APP_ENV" => "testing", "DB_CONNECTION" => "mysql", "DB_DATABASE" => "blapos_testing", "DATABASE_URL" => "", "CACHE_DRIVER" => "array", "SESSION_DRIVER" => "array", "QUEUE_CONNECTION" => "sync", "MAIL_MAILER" => "array"] as $key => $value) {

    putenv($key."=".$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;

}
require $root."/vendor/autoload.php";

$app = require $root."/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();

final class HttpErrorBenchmarkFailure extends RuntimeException {
}

final class HttpErrorScaleWriter extends HttpErrorDatabaseWriter {

    public bool $capturing = false;
    public bool $retainReplay = true;
    public int $captureSqlViolations = 0;
    public int $writeCalls = 0;
    public int $attemptedRecords = 0;
    public int $connectionsOpened = 0;
    public array $writeSamples = [];
    public array $replay = [];

    public function open(array $settings): PDO {

        return parent::connect($settings);

    }

    /** Administrative oracles are deliberately independent of the product's short delivery timeout. */
    public function inspect(array $settings): PDO {

        $settings = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration($settings);
        $previous = ini_get("mysqlnd.net_read_timeout");

        if($previous === false || ini_set("mysqlnd.net_read_timeout", "30") === false) throw new HttpErrorBenchmarkFailure("inspector_timeout_unavailable");

        try {

            $dsn = !empty($settings["unix_socket"])
                ? "mysql:unix_socket=".$settings["unix_socket"].";dbname=".$settings["database"].";charset=utf8mb4"
                : "mysql:host=".$settings["host"].";port=".($settings["port"] ?? 3306).";dbname=".$settings["database"].";charset=utf8mb4";
            $pdo = new PDO($dsn, (string) $settings["username"], (string) ($settings["password"] ?? ""), array_replace($settings["options"] ?? [], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_PERSISTENT => false,
                PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 1,
            ]));

        }finally {

            ini_set("mysqlnd.net_read_timeout", $previous);

        }

        $pdo->exec("SET SESSION time_zone='+00:00',innodb_lock_wait_timeout=1,lock_wait_timeout=1");

        return $pdo;

    }

    protected function connect(array $settings): PDO {

        if($this->capturing) {

            $this->captureSqlViolations++;
            throw new HttpErrorBenchmarkFailure("sql_during_capture");

        }
        $this->connectionsOpened++;

        return parent::connect($settings);

    }

    public function write(array $destination, array $records): void {

        if($this->capturing) {

            $this->captureSqlViolations++;
            throw new HttpErrorBenchmarkFailure("writer_during_capture");

        }
        $start = hrtime(true);
        parent::write($destination, $records);
        $elapsed = (hrtime(true) - $start) / 1000000;
        $this->writeCalls++;
        $this->attemptedRecords += count($records);

        if($this->writeCalls === 1 || $this->writeCalls % 4 === 0) $this->writeSamples[] = $elapsed;

        if($this->retainReplay) foreach($records as $record) {

            if(count($this->replay) >= 10000) break;
            $this->replay[] = ["destination" => $destination, "record" => $record];

        }

    }

}

$assert = static function(bool $condition, string $code): void {

    if(!$condition) throw new HttpErrorBenchmarkFailure($code);

};

$writeJson = static function(string $path, array $data): void {

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    $stream = @fopen($path.".tmp", "xb");

    if($stream === false) throw new HttpErrorBenchmarkFailure("artifact_temporary_file_unavailable");
    @chmod($path.".tmp", 0600);

    try {

        $written = 0;

        while($written < strlen($json)) {

            $count = fwrite($stream, substr($json, $written));

            if($count === false || $count === 0) throw new HttpErrorBenchmarkFailure("artifact_write_failed");
            $written += $count;

        }

        if(!fsync($stream)) throw new HttpErrorBenchmarkFailure("artifact_sync_failed");

    }finally {

        fclose($stream);

    }

    $publisher = new class extends HttpErrorSpool {

        public function publish(string $source, string $destination): bool {

            return $this->replaceFile($source, $destination);

        }

    };

    if(!$publisher->publish($path.".tmp", $path)) throw new HttpErrorBenchmarkFailure("artifact_replace_failed");

};

$stats = static function(array $values): array {

    sort($values, SORT_NUMERIC);
    $count = count($values);

    return ["samples" => $count, "p50_ms" => $count ? round($values[max(0, (int) ceil($count * .5) - 1)], 6) : null,
        "p95_ms" => $count ? round($values[max(0, (int) ceil($count * .95) - 1)], 6) : null,
        "min_ms" => $count ? round($values[0], 6) : null, "max_ms" => $count ? round($values[$count - 1], 6) : null];

};

$sourcePaths = [
    "app/Services/Security/HttpErrors/HttpErrorDestination.php", "app/Services/Security/HttpErrors/HttpErrorSpool.php",
    "app/Services/Security/HttpErrors/HttpErrorPersistenceService.php", "app/Services/Security/HttpErrors/HttpErrorDatabaseWriter.php",
    "app/Services/Security/ErrorReferenceService.php", "app/Exceptions/ErrorReference.php", "app/Listeners/PersistHttpError.php",
    "app/Http/Middleware/CorrelateHttpErrors.php", "app/Http/Middleware/ResolveTenant.php", "app/Console/Kernel.php", "config/error-persistence.php",
    "database/migrations/2026_12_01_000001_create_http_exceptions_table.php", "database/migrations/landlord/2026_12_01_000001_create_http_exceptions_table.php",
    "app/Services/Security/HttpErrors/HttpErrorConnectionFactory.php",
];

if(isset($options["platform-queries"])) $sourcePaths = [...$sourcePaths,
"app/Services/Platform/HttpErrors/HttpErrorQueryService.php", "app/Services/Platform/HttpErrors/HttpErrorCursor.php",
"scripts/benchmarks/http-error-platform-queries.php",
];

if(isset($options["platform-exports"])) $sourcePaths = array_values(array_unique([...$sourcePaths,
    "app/Services/Platform/HttpErrors/HttpErrorQueryService.php", "app/Services/Platform/HttpErrors/HttpErrorCsvFile.php",
    "app/Services/Platform/HttpErrors/HttpErrorCsvDownloadResponse.php",
    "app/Services/Platform/HttpErrors/HttpErrorExportService.php", "app/Models/System/Tenancy/HttpErrorExport.php",
    "config/http-error-exports.php", "database/migrations/landlord/2026_12_01_000002_create_http_error_exports_table.php",
    "scripts/benchmarks/http-error-platform-exports.php",
]));

$hashes = static function() use ($sourcePaths, $root): array {

    $result = [];

    foreach($sourcePaths as $path) $result[$path] = hash_file("sha256", $root."/".$path);

    return $result;

};

$footprint = static function(string $path): array {

    $bytes = 0;
    $files = 0;
    $journal = 0;
    $draft = 0;

    foreach(glob($path."/*") ?: [] as $file) if(is_file($file)) {

        clearstatcache(true, $file);
        $size = filesize($file);
        $bytes += $size;
        $files++;

        if(str_ends_with($file, ".open") || str_ends_with($file, ".processing")) $journal += $size;

        if(str_ends_with($file, ".tmp")) $draft += $size;

    }

    return ["bytes" => $bytes, "files" => $files, "journal_bytes" => $journal, "draft_bytes" => $draft];

};

$settings = config("database.connections.mysql");
$settings["url"] = null;
$assert(($settings["driver"] ?? null) === "mysql" && in_array($settings["host"] ?? null, ["127.0.0.1", "localhost", "::1"], true), "loopback_mysql_required");
$writer = new HttpErrorScaleWriter;
$adminSettings = array_replace($settings, ["database" => "information_schema"]);

try {

    $admin = $writer->open($adminSettings);

}catch(Throwable $failure) {

    fwrite(STDERR, "Local benchmark administration connection failed (".get_class($failure)."). No schema was created.\n");
    exit(1);

}
$created = false;

$manifest = null;
$pdo = null;
$handler = null;
$stage = "prepare";
$started = hrtime(true);
$report = ["started_at" => gmdate(DATE_ATOM), "method" => "Declared hybrid: capture-rows use real captureService/native file log/fsync and real drain; remaining scale rows use actual HttpErrorDatabaseWriter in250-record batches with DTOs derived from a real captured record. No direct SQL seed; not one million HTTP requests or full capture pipelines.",
    "percentiles" => "nearest rank; capture sampled evenly (at most1001), SQL batches sampled every fourth; no incomplete sample is assigned a latency",
    "rows_requested" => $rows, "capture_rows_requested" => $captureRows, "capture_window" => $window, "source_sha256_before" => $hashes(), "runner_sha256" => hash_file("sha256", __FILE__),
    "environment" => ["php" => PHP_VERSION, "os" => PHP_OS_FAMILY, "server_host" => "loopback", "queue" => config("queue.default")]];

$verify = static function(array $ownership) use ($assert, $databasePattern, $writer, $settings, $storage): PDO {

    $assert(preg_match($databasePattern, $ownership["database"] ?? "") === 1 && preg_match("/^[a-f0-9]{48}\$/D", $ownership["nonce"] ?? "") === 1, "invalid_ownership_manifest");
    $assert(($ownership["tenant_database"] ?? "") === $ownership["database"]."_tenant", "invalid_owned_tenant_schema");
    $assert(($ownership["artifact_directory"] ?? "") === $storage."/".$ownership["database"]."-artifacts", "invalid_owned_artifact_directory");
    $connection = $writer->open(array_replace($settings, ["database" => $ownership["database"]]));
    $assert($connection->query("SELECT DATABASE()")->fetchColumn() === $ownership["database"], "wrong_owned_connection");
    $nonces = $connection->query("SELECT nonce FROM http_error_benchmark_guard")->fetchAll(PDO::FETCH_COLUMN);
    $assert(count($nonces) === 1 && hash_equals($ownership["nonce"], $nonces[0]), "ownership_nonce_mismatch");

    return $connection;

};

$cleanup = static function(array $ownership) use ($verify, $writer, $adminSettings, $storage, $assert): void {

    // Administrative verification follows minutes of writes; do not reuse an idle observer socket.
    $previousTimeout = config("error-persistence.read_timeout_seconds", 2);
    config(["error-persistence.read_timeout_seconds" => 30]);

    try {

        $admin = $writer->open($adminSettings);

    }finally {

        config(["error-persistence.read_timeout_seconds" => $previousTimeout]);

    }

    $connection = $verify($ownership);

    $connection = null;

    if($ownership["tenant_created"] ?? false) {

        $statement = $admin->prepare("SELECT nonce FROM `".$ownership["tenant_database"]."`.http_error_benchmark_guard");
        $statement->execute();
        $nonces = $statement->fetchAll(PDO::FETCH_COLUMN);
        $assert(count($nonces) === 1 && hash_equals($ownership["nonce"], $nonces[0]), "tenant_ownership_nonce_mismatch");
        $admin->exec("DROP DATABASE `".$ownership["tenant_database"]."`");

    }
    $admin->exec("DROP DATABASE `".$ownership["database"]."`");

    $statement = $admin->prepare("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name IN (?,?)");
    $statement->execute([$ownership["database"], ($ownership["tenant_created"] ?? false) ? $ownership["tenant_database"] : $ownership["database"]]);
    $assert((int) $statement->fetchColumn() === 0, "owned_schema_not_removed");
    $directory = $ownership["artifact_directory"];

    if(is_dir($directory)) {

        $resolved = realpath($directory);
        $assert($resolved !== false && dirname($resolved) === $storage && basename($resolved) === $ownership["database"]."-artifacts" && !is_link($directory), "unsafe_owned_artifact_cleanup");
        $remove = static function(string $path) use (&$remove, $assert): void {

            foreach(scandir($path) as $name) {

                if(in_array($name, [".", ".."], true)) continue;
                $entry = $path.DIRECTORY_SEPARATOR.$name;
                $assert(!is_link($entry), "unexpected_owned_symlink");

                if(is_dir($entry)) $remove($entry);
                else unlink($entry);

            }
            $removed = false;

            foreach(range(1, 10) as $_) {

                if(@rmdir($path)) {

                    $removed = true;
                    break;

                }
                usleep(20000);

            }
            $assert($removed, "owned_artifact_directory_not_released");

        };

        $remove($resolved);

    }

};

try {

    if(isset($options["cleanup-only"])) {

        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $cleanup($manifest);
        $manifest["cleaned_up"] = true;
        $writeJson($manifestPath, $manifest);
        echo "Removed the manifest-owned benchmark database and artifacts.\n";
        exit(0);

    }
    $assert(disk_free_space($storage) >= 2 * 1024 * 1024 * 1024, "two_gib_free_storage_required");

    $manifest = ["database" => $database, "tenant_database" => $database."_tenant", "tenant_created" => false, "nonce" => bin2hex(random_bytes(24)), "artifact_directory" => $storage."/".$database."-artifacts", "created_at" => gmdate(DATE_ATOM), "cleaned_up" => false];
    $admin->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $ownedSettings = array_replace($settings, ["database" => $database]);
    $pdo = $writer->open($ownedSettings);
    $assert($pdo->query("SELECT DATABASE()")->fetchColumn() === $database, "wrong_owned_connection");
    $pdo->exec("CREATE TABLE http_error_benchmark_guard (nonce CHAR(48) NOT NULL)");
    $pdo->prepare("INSERT INTO http_error_benchmark_guard(nonce) VALUES(?)")->execute([$manifest["nonce"]]);
    $writeJson($manifestPath, $manifest);
    $admin->exec("CREATE DATABASE `".$manifest["tenant_database"]."` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $manifest["tenant_created"] = true;
    $writeJson($manifestPath, $manifest);
    $tenantSettings = array_replace($settings, ["database" => $manifest["tenant_database"]]);
    $tenantPdo = $writer->open($tenantSettings);
    $tenantPdo->exec("CREATE TABLE http_error_benchmark_guard (nonce CHAR(48) NOT NULL)");
    $tenantPdo->prepare("INSERT INTO http_error_benchmark_guard(nonce) VALUES(?)")->execute([$manifest["nonce"]]);
    $writeJson($manifestPath, $manifest);
    mkdir($manifest["artifact_directory"], 0700, true);
    $urlHost = str_contains((string) $settings["host"], ":") ? "[".$settings["host"]."]" : $settings["host"];
    $urlSettings = array_replace($tenantSettings, ["url" => "mysql://".rawurlencode((string) $settings["username"]).":".rawurlencode((string) $settings["password"])."@".$urlHost.":".$settings["port"]."/".$database]);
    config(["database.default" => "mysql", "database.connections.mysql" => $ownedSettings, "database.connections.landlord" => $ownedSettings,
        "database.connections.http_error_benchmark_tenant" => $tenantSettings, "database.connections.tenant" => $urlSettings,
        "tenancy.landlord_connection" => "landlord", "tenancy.tenant_connection" => "tenant", "tenancy.database_prefix" => "blapos_testing_http_errors_",
        "error-persistence.spool_path" => $manifest["artifact_directory"]."/spool", "error-persistence.enabled" => true]);
    DB::purge("mysql");
    DB::purge("landlord");
    DB::purge("tenant");
    DB::purge("http_error_benchmark_tenant");
    $assert(Artisan::call("migrate", ["--database" => "landlord", "--path" => "database/migrations/landlord", "--force" => true, "--no-interaction" => true]) === 0, "normal_landlord_migrations_failed");
    $assert(Artisan::call("migrate", ["--database" => "http_error_benchmark_tenant", "--path" => "database/migrations/2026_12_01_000001_create_http_exceptions_table.php", "--force" => true, "--no-interaction" => true]) === 0, "normal_tenant_migration_failed");

    foreach(["central" => $pdo, "tenant" => $tenantPdo] as $role => $schemaConnection) {

        $columns = $schemaConnection->query("SHOW COLUMNS FROM http_exceptions")->fetchAll(PDO::FETCH_ASSOC);
        $types = array_column($columns, "Type", "Field");
        $assert(strtolower($types["error_uuid"] ?? "") === "binary(16)" && strtolower($types["tenant_uuid"] ?? "") === "binary(16)", "uuid_columns_are_not_binary16");
        $report["physical_columns"][$role] = $columns;

    }
    $tenantUuid = (string) Str::uuid();

    $pdo->prepare("INSERT INTO tenant_databases(public_id,slug,database_name,status) VALUES(?,?,?,'active')")->execute([$tenantUuid, "http-error-benchmark", $manifest["tenant_database"]]);
    $tenantModel = (new App\Models\System\Tenancy\TenantDatabase(["public_id" => $tenantUuid, "database_name" => $manifest["tenant_database"]]))->syncOriginal();
    $tenantDestination = HttpErrorDestination::tenant($tenantModel);
    $assert($tenantDestination->type === "tenant", "benchmark_destination_not_tenant");
    $handler = new StreamHandler($manifest["artifact_directory"]."/http-error.log", MonologLogger::WARNING);
    Log::swap(new Logger(new MonologLogger("http-error-benchmark", [$handler])));
    $spool = app(HttpErrorSpool::class);
    $service = new HttpErrorPersistenceService($spool, $writer);
    $references = app(ErrorReferenceService::class);
    $routes = [];

    foreach(["validation", "unavailable", "access"] as $name) $routes[] = (new Route(["GET", "POST", "PATCH"], "_benchmark/http-errors/".$name, static fn() => null))->name("benchmark.http-errors.".$name);
    $capturing = false;
    $captureQueries = 0;
    DB::listen(function() use (&$capturing, &$captureQueries): void {

        if($capturing) $captureQueries++;

    });

    $peakSpool = ["bytes" => 0, "files" => 0, "journal_bytes" => 0, "draft_bytes" => 0];
    $drainTotals = ["delivered" => 0, "failed" => 0, "invalid" => 0, "io_failed" => 0];
    $flush = static function() use ($service, $spool, $footprint, &$peakSpool, &$drainTotals, $assert): void {

        $state = $footprint($spool->path());

        foreach($peakSpool as $key => $value) $peakSpool[$key] = max($value, $state[$key]);

        foreach(range(1, 100) as $_) {

            $summary = $service->drain();

            foreach($drainTotals as $key => $value) $drainTotals[$key] += $summary[$key];
            $assert($summary["failed"] === 0 && $summary["invalid"] === 0 && $summary["io_failed"] === 0, "pipeline_delivery_failed");

            if($footprint($spool->path())["journal_bytes"] === 0) return;

        }
        throw new HttpErrorBenchmarkFailure("pipeline_drain_did_not_finish");

    };

    $centralRequest = Request::create("http://localhost/_benchmark/http-errors/central");
    $service->capture($centralRequest, new Response("", 503));
    $flush();
    $assert((int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === 1 && (int) $tenantPdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === 0, "central_destination_crossed_tenant");
    $writer->replay = [];
    $writer->writeCalls = 0;
    $writer->attemptedRecords = 0;
    $writer->writeSamples = [];
    $drainTotals = ["delivered" => 0, "failed" => 0, "invalid" => 0, "io_failed" => 0];
    $centralPdo = $pdo;
    $pdo = $tenantPdo;
    $report["environment"] += ["mysql_version" => $pdo->query("SELECT VERSION()")->fetchColumn(), "table" => "http_exceptions", "fresh_normal_migrations" => ["central" => "database/migrations/landlord", "tenant" => "database/migrations/2026_12_01_000001_create_http_exceptions_table.php"], "php_mysql_driver" => $pdo->getAttribute(PDO::ATTR_CLIENT_VERSION)];
    $report["environment"]["mysql_durability_and_cache"] = $pdo->query("SELECT @@innodb_flush_log_at_trx_commit AS innodb_flush_log_at_trx_commit,@@sync_binlog AS sync_binlog,@@log_bin AS log_bin,@@innodb_buffer_pool_size AS innodb_buffer_pool_size")->fetch(PDO::FETCH_ASSOC);
    $report["configuration"] = array_intersect_key(config("error-persistence"), array_flip(["shards", "segments_per_shard", "segment_bytes", "record_bytes", "batch_size", "drain_seconds", "connect_timeout_seconds", "read_timeout_seconds", "cooldown_seconds", "retention_days", "retention_batch_size", "retention_batches_per_destination"]));
    $lookupTargets = [];

    while(count($lookupTargets) < 1000) $lookupTargets[random_int(0, $rows - 1)] = true;
    $lookupOracle = [];
    $stage = "capture";
    $seedStart = hrtime(true);
    $samples = [];
    $sampleEvery = max(1, (int) ceil($captureRows / 1000));

    for($index = 0; $index < $captureRows; $index++) {

        $request = Request::create("http://localhost/_benchmark/http-errors", ["GET", "POST", "PATCH"][$index % 3]);
        $request->setRouteResolver(static fn() => $routes[$index % 3]);
        $request->attributes->set(HttpErrorDestination::ATTRIBUTE, $tenantDestination);
        $references->reference($request)->exceptionContext = ["exception_class" => [RuntimeException::class, InvalidArgumentException::class, LogicException::class][$index % 3], "file" => "benchmark/SyntheticHttpError.php", "line" => 1 + $index % 50];
        $response = new Response("", 400 + $index % 200);
        $capturing = true;
        $writer->capturing = true;
        $clock = hrtime(true);
        $service->capture($request, $response);
        $elapsed = (hrtime(true) - $clock) / 1000000;
        $capturing = false;
        $writer->capturing = false;

        if($index % $sampleEvery === 0) $samples[] = $elapsed;
        $assert($request->attributes->get(ErrorReference::ATTRIBUTE)->captured, "request_not_marked_captured");

        if(isset($lookupTargets[$index])) $lookupOracle[] = ["uuid" => $request->attributes->get(ErrorReference::ATTRIBUTE)->id, "status" => 400 + $index % 200];

        if($index === 0) {

            $flush();
            $assert((int) $centralPdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === 1, "registry_tenant_or_database_url_override_failed");

        }

        if(($index + 1) % $window === 0 || $index + 1 === $captureRows) $flush();

        if(($index + 1) % 1000 === 0 || $index + 1 === $captureRows) echo "Captured and drained ".($index + 1)." / {$captureRows}; elapsed ".round((hrtime(true) - $seedStart) / 1000000000, 2)."s\n";

    }
    $report["pipeline"] = ["events" => $captureRows, "seconds" => round((hrtime(true) - $seedStart) / 1000000000, 6), "capture_service" => $stats($samples), "capture_sampling_interval" => $sampleEvery,
        "capture_excludes" => "Request construction, UUID construction, HTTP kernel, response rendering and networking; includes safe native file log and actual spool fsync",
        "capture_sql_queries" => $captureQueries + $writer->captureSqlViolations, "sql_batches" => $writer->writeCalls, "sql_batch_latency" => $stats($writer->writeSamples), "spool_peak_observed_at_flush_boundaries" => $peakSpool, "drain" => $drainTotals];

    $assert($captureQueries === 0 && $writer->captureSqlViolations === 0, "sql_during_capture");
    $stage = "writer_scale";
    $writer->writeCalls = 0;
    $writer->writeSamples = [];
    $scaleStart = hrtime(true);
    $template = $writer->replay[0];
    $batch = [];

    for($index = $captureRows; $index < $rows; $index++) {

        $record = $template["record"];
        $record["uuid"] = (string) Str::uuid();
        $record["occurred_at"] = (new DateTimeImmutable("now", new DateTimeZone("UTC")))->format("Y-m-d H:i:s.u");
        $record["status"] = 400 + $index % 200;
        $record["method"] = ["GET", "POST", "PATCH"][$index % 3];
        $record["route_name"] = $routes[$index % 3]->getName();
        $record["route_template"] = $routes[$index % 3]->uri();
        $record["exception_class"] = [RuntimeException::class, InvalidArgumentException::class, LogicException::class][$index % 3];
        $record["source_line"] = 1 + $index % 50;

        if(isset($lookupTargets[$index])) $lookupOracle[] = ["uuid" => $record["uuid"], "status" => $record["status"]];
        $batch[] = $record;

        if(count($batch) === 250 || $index + 1 === $rows) {

            $writer->write($tenantDestination->toArray(), $batch);
            $batch = [];

        }

        if(($index + 1) % 100000 === 0 || $index + 1 === $rows) echo "Total capture+writer rows ".($index + 1)." / {$rows}; writer elapsed ".round((hrtime(true) - $scaleStart) / 1000000000, 2)."s\n";

    }
    $writer->retainReplay = false;

    $report["writer_scale"] = ["events" => $rows - $captureRows, "batch_size" => 250, "sql_batches" => $writer->writeCalls,
        "seconds_including_dto_and_uuid_construction" => round((hrtime(true) - $scaleStart) / 1000000000, 6), "sql_batch_latency" => $stats($writer->writeSamples),
        "method" => "Actual product writer and validations, independent PDO and normal indexes; skips HTTP capture, native error log and journal/fsync for these synthetic scale DTOs."];

    $stage = "verify";
    // Full-table validation is outside ingestion and can exceed the product writer's2s read budget.
    $previousTimeout = config("error-persistence.read_timeout_seconds", 2);
    $pdo = $writer->inspect($tenantSettings);
    $centralPdo = $writer->inspect($ownedSettings);
    $report["environment"]["inspection_read_timeout_seconds"] = 30;

    $report["environment"]["writer_read_timeout_seconds_unchanged"] = $previousTimeout;
    $table = $pdo->query("SELECT COUNT(*) AS rows_count,COUNT(DISTINCT error_uuid) AS unique_uuids,MIN(status) AS min_status,MAX(status) AS max_status,SUM((ORD(SUBSTRING(error_uuid,7,1)) & 240)=64 AND (ORD(SUBSTRING(error_uuid,9,1)) & 192)=128) AS uuid_v4 FROM http_exceptions")->fetch(PDO::FETCH_ASSOC);
    $assert((int) $table["rows_count"] === $rows && (int) $table["unique_uuids"] === $rows && (int) $table["uuid_v4"] === $rows && (int) $table["min_status"] === 400 && (int) $table["max_status"] === 599, "seed_cardinality_or_uuid_mismatch");
    $report["seed_validation"] = $table;
    $distribution = $pdo->query("SELECT status,COUNT(*) AS n FROM http_exceptions GROUP BY status ORDER BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $assert(count($distribution) === 200, "status_distribution_missing_codes");

    foreach($distribution as $status => $amount) $assert((int) $amount === (int) floor(($rows - 1 - ((int) $status - 400)) / 200) + 1, "status_distribution_mismatch");
    $report["seed_validation"]["status_distribution"] = $distribution;
    $report["tenant_isolation"] = ["separate_owned_schemas" => 2, "central_probe_rows" => (int) $centralPdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn(), "tenant_rows" => $rows, "tenant_url_database_intentionally_different_from_registry" => true, "registry_override_verified" => true];
    $stage = "sql_deduplication";
    $replayStart = hrtime(true);
    $writer->writeCalls = 0;
    $writer->writeSamples = [];

    foreach(array_chunk($writer->replay, 250) as $events) $writer->write($tenantDestination->toArray(), array_column($events, "record"));
    $sqlReplaySeconds = (hrtime(true) - $replayStart) / 1000000000;
    $assert((int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === $rows, "sql_duplicate_replay_added_rows");
    $report["sql_deduplication"] = ["events" => count($writer->replay), "seconds" => round($sqlReplaySeconds, 6), "batch_size" => 250, "sql_batches" => $writer->writeCalls, "sql_batch_latency" => $stats($writer->writeSamples), "unique_rows_unchanged" => true];
    $stage = "spool_replay";
    $replayStart = hrtime(true);
    $spoolReplay = array_slice($writer->replay, 0, 100);

    foreach($spoolReplay as $index => $event) {

        $assert($spool->append($event), "replay_append_failed");

        if(($index + 1) % $window === 0 || $index + 1 === count($spoolReplay)) $flush();

    }
    $assert((int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === $rows, "duplicate_replay_added_rows");

    $report["spool_replay"] = ["events" => count($spoolReplay), "seconds" => round((hrtime(true) - $replayStart) / 1000000000, 6), "method" => "Real journal append/fsync and real drain+writer duplicate replay", "unique_rows_unchanged" => true];
    $stage = "lookup";
    $lookup = $pdo->prepare("SELECT status FROM http_exceptions WHERE error_uuid=?");
    $lookupSamples = [];

    $assert(count($lookupOracle) === 1000, "lookup_generation_sample_missing");
    shuffle($lookupOracle);

    foreach($lookupOracle as $expected) {

        $clock = hrtime(true);
        $lookup->execute([hex2bin(str_replace("-", "", $expected["uuid"]))]);
        $actual = $lookup->fetchColumn();
        $lookupSamples[] = (hrtime(true) - $clock) / 1000000;
        $assert((int) $actual === (int) $expected["status"], "uuid_lookup_mismatch");

    }
    $report["uuid_lookup"] = $stats($lookupSamples) + ["selection" => "1000 uniformly sampled generation positions retained as UUID/status during ingest, then shuffled direct BINARY16 UUID lookups without PK prefetch. Cache is mixed/warm after ingest and validation scans; no forced cold reads or SLA claim."];

    if(isset($options["platform-queries"])) {

        $stage = "platform_queries";
        $queryBenchmark = require __DIR__."/http-error-platform-queries.php";
        $report["platform_queries"] = $queryBenchmark($pdo, $tenantUuid, $rows, $lookupOracle, $stats, $assert);

    }

    if(isset($options["platform-exports"])) {

        $stage = "platform_exports";
        $exportBenchmark = require __DIR__."/http-error-platform-exports.php";
        $report["platform_exports"] = $exportBenchmark($pdo, $tenantUuid, $rows, $lookupOracle, $manifest["artifact_directory"]."/exports", $stats, $assert);

    }

    $stage = "retention";
    $template = $writer->replay[0];
    $oldCount = $rows >= 1000000 ? 20000 : 2000;
    $recentCount = 1000;

    $batch = [];

    foreach(range(0, $oldCount + $recentCount - 1) as $index) {

        $event = $template;
        $event["record"]["uuid"] = (string) Str::uuid();
        $event["record"]["occurred_at"] = gmdate("Y-m-d H:i:s", $index < $oldCount ? time() - 40 * 86400 : time()).".000000";
        $batch[] = $event["record"];

        if(count($batch) === 250 || $index + 1 === $oldCount + $recentCount) {

            $writer->write($tenantDestination->toArray(), $batch);
            $batch = [];

        }

    }
    $beforePrune = (int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn();

    $pruneSamples = [];
    $pruneNoopSamples = [];
    $deleted = 0;
    $retentionBatches = config("error-persistence.retention_batches_per_destination", 10);
    config(["error-persistence.retention_batches_per_destination" => 1]);

    try {

        foreach(range(1, 100) as $_) {

            $clock = hrtime(true);
            $summary = $service->prune();
            $latency = (hrtime(true) - $clock) / 1000000;

            if($summary["deleted"] > 0) $pruneSamples[] = $latency;
            else $pruneNoopSamples[] = $latency;
            $assert($summary["failed"] === 0, "retention_failed");
            $deleted += $summary["deleted"];

            if($summary["deleted"] === 0) break;

        }

    }finally {

        config(["error-persistence.retention_batches_per_destination" => $retentionBatches]);

    }
    $afterPrune = (int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn();

    $assert($beforePrune === $rows + $oldCount + $recentCount && $deleted === $oldCount && $afterPrune === $rows + $recentCount, "retention_removed_recent_rows_or_missed_expired_rows");
    $report["retention"] = ["expired_appended_after_seed" => $oldCount, "recent_appended_after_expired" => $recentCount, "deleted" => $deleted, "recent_rows_preserved" => $afterPrune,
        "fixture_preparation" => "Synthetic expired/recent DTOs through real product writer in250-record batches; no journal/fsync capture claim for retention fixtures.",
        "temporary_retention_batches_per_destination" => 1, "restored_retention_batches_per_destination" => $retentionBatches,
        "service_call_with_expired_rows" => $stats($pruneSamples), "service_noop" => $stats($pruneNoopSamples)];

    $stage = "unresolved_registry_repair";
    $centralPdo->prepare("UPDATE tenant_databases SET database_name=? WHERE public_id=?")->execute(["../invalid", $tenantUuid]);
    $unresolved = (new App\Models\System\Tenancy\TenantDatabase(["public_id" => $tenantUuid, "database_name" => "../invalid"]))->syncOriginal();
    $repairService = new HttpErrorPersistenceService($spool, new HttpErrorDatabaseWriter);
    $request = Request::create("http://localhost/_benchmark/http-errors/unresolved");
    $request->attributes->set(HttpErrorDestination::ATTRIBUTE, HttpErrorDestination::tenant($unresolved));
    $repairService->capture($request, new Response("", 503));
    $repairUuid = $request->attributes->get(ErrorReference::ATTRIBUTE)->id;
    $pending = $repairService->drain();
    $assert($pending["failed"] >= 1 && $footprint($spool->path())["journal_bytes"] > 0 && (int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === $afterPrune, "unresolved_event_was_not_retained");
    $centralPdo->prepare("UPDATE tenant_databases SET database_name=? WHERE public_id=?")->execute([$manifest["tenant_database"], $tenantUuid]);
    $repaired = $repairService->drain();
    $statement = $pdo->prepare("SELECT tenant_uuid FROM http_exceptions WHERE error_uuid=?");
    $statement->execute([hex2bin(str_replace("-", "", $repairUuid))]);
    $assert($repaired["delivered"] === 1 && $statement->fetchColumn() === hex2bin(str_replace("-", "", $tenantUuid)) && (int) $centralPdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === 1, "registry_repair_changed_uuid_or_crossed_destination");
    $report["tenant_isolation"]["unresolved_same_uuid_delivered_only_to_repaired_tenant"] = true;
    $stage = "unavailable_tenant";
    $badUuid = (string) Str::uuid();
    $centralPdo->prepare("INSERT INTO tenant_databases(public_id,slug,database_name,status) VALUES(?,?,?,'active')")->execute([$badUuid, "http-error-missing", $database."_missing"]);
    $bad = (new App\Models\System\Tenancy\TenantDatabase(["public_id" => $badUuid, "database_name" => $database."_missing"]))->syncOriginal();
    $request = Request::create("http://localhost/_benchmark/http-errors/unavailable");
    $request->attributes->set(HttpErrorDestination::ATTRIBUTE, HttpErrorDestination::tenant($bad));
    $service->capture($request, new Response("", 503));
    $failedDrain = $service->drain();
    $assert($failedDrain["failed"] >= 1 && $footprint($spool->path())["journal_bytes"] > 0 && (int) $centralPdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === 1 && (int) $pdo->query("SELECT COUNT(*) FROM http_exceptions")->fetchColumn() === $afterPrune + 1, "unavailable_tenant_fell_back_to_other_database");
    $report["tenant_isolation"]["unavailable_tenant_retained_without_central_fallback"] = true;
    $pdo->query("ANALYZE TABLE http_exceptions")->fetchAll();
    $report["physical_indexes"] = $pdo->query("SHOW INDEX FROM http_exceptions")->fetchAll(PDO::FETCH_ASSOC);
    $report["table_storage"] = ["statistics_are_estimates" => true, "after_owned_table_analyze" => true, "values" => $pdo->query("SELECT table_rows,data_length,index_length FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='http_exceptions'")->fetch(PDO::FETCH_ASSOC)];
    $report["source_sha256_after"] = $hashes();
    $assert($report["source_sha256_before"] === $report["source_sha256_after"], "product_sources_changed_during_measurement");
    $report["product_sources_unchanged"] = true;
    $report["native_log_bytes"] = is_file($manifest["artifact_directory"]."/http-error.log") ? filesize($manifest["artifact_directory"]."/http-error.log") : 0;
    $report["completed"] = true;

}catch(Throwable $failure) {

    $report["completed"] = false;
    $report["failure"] = ["stage" => $stage, "class" => get_class($failure), "code" => $failure instanceof HttpErrorBenchmarkFailure ? $failure->getMessage() : "infrastructure_failure"];

    if($failure instanceof PDOException) {

        $report["failure"]["sqlstate"] = $failure->errorInfo[0] ?? $failure->getCode();
        $report["failure"]["driver_errno"] = $failure->errorInfo[1] ?? null;

    }
    fwrite(STDERR, "Benchmark failed in {$stage}: ".$report["failure"]["code"]." (".get_class($failure).")\n");

}finally {

    if($handler !== null) $handler->close();
    $checkpointSaved = false;

    if(!isset($options["cleanup-only"])) {

        try {

            $report["elapsed_before_cleanup_seconds"] = round((hrtime(true) - $started) / 1000000000, 6);
            $report["cleanup"] = ["owned_database_removed" => false, "pending" => true];
            $writeJson($reportPath, $report);
            $checkpointSaved = true;

        }catch(Throwable $checkpointFailure) {

            fwrite(STDERR, "Evidence checkpoint failed; preserving owned databases and manifest for guarded recovery.\n");
            $report["completed"] = false;

        }

    }

    if($created && $manifest !== null && $checkpointSaved) {

        try {

            $cleanup($manifest);
            $manifest["cleaned_up"] = true;
            $manifest["cleaned_at"] = gmdate(DATE_ATOM);
            $writeJson($manifestPath, $manifest);
            $report["cleanup"] = ["owned_database_removed" => true, "owned_schemas_removed" => ($manifest["tenant_created"] ?? false) ? 2 : 1, "remaining_schemas" => 0, "ownership_guard_verified" => true, "private_manifest_updated" => true];

        }catch(Throwable $cleanupFailure) {

            $report["cleanup"] = ["owned_database_removed" => false, "class" => get_class($cleanupFailure)];

            if($cleanupFailure instanceof PDOException) {

                $report["cleanup"]["sqlstate"] = $cleanupFailure->errorInfo[0] ?? $cleanupFailure->getCode();
                $report["cleanup"]["driver_errno"] = $cleanupFailure->errorInfo[1] ?? null;

            }
            $report["completed"] = false;

        }

    }
    $report["elapsed_seconds"] = round((hrtime(true) - $started) / 1000000000, 6);

    $report["peak_memory_bytes"] = memory_get_peak_usage(true);
    $report["finished_at"] = gmdate(DATE_ATOM);

    if(!isset($options["cleanup-only"]) && $checkpointSaved) $writeJson($reportPath, $report);

}
exit(($report["completed"] ?? false) ? 0 : 1);
