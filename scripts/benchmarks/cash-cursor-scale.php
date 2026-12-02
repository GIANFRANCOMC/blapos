<?php

declare(strict_types=1);

/** Isolated, opt-in MySQL workload. Never connects an existing tenant for writes. */
use App\Services\System\Database\{SystemCatalogSyncService};
use App\Services\System\Organizations\Companies\{CompanyProvisioningService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Database\Seeders\{SystemNavigationSeeder};
use Illuminate\Contracts\Console\{Kernel};
use Illuminate\Support\Facades\{Artisan, DB};

$options = getopt("", ["run", "rows:", "batch:", "prepare-only", "measure-only:", "cleanup-only:", "keep-database", "report:", "measurement:", "phase:", "baseline-report:", "query-timeout:", "acknowledge-snapshot-instrumentation"]);

if(!isset($options["run"])) {

    fwrite(STDERR, "Opt in with --run. Default: 2,000,000 rows in each of three tables in a newly created local testing database.\n");
    exit(1);

}

$projectRoot = dirname(__DIR__, 2);

$measurement = (string) ($options["measurement"] ?? "cursor");

if(!in_array($measurement, ["cursor", "textSearch", "rareSearch"], true)) {

    fwrite(STDERR, "Choose --measurement=cursor, textSearch or rareSearch. No database was connected.\n");
    exit(1);

}

$helperPath = __DIR__.match($measurement) {
    "textSearch" => "/cash-text-measure.php", "rareSearch" => "/cash-rare-measure.php", default => "/cash-cursor-measure.php",
};
$measurementClass = match($measurement) {
    "textSearch" => "CashTextScaleMeasurement", "rareSearch" => "CashRareScaleMeasurement", default => "CashCursorScaleMeasurement",
};
$rarePhase = (string) ($options["phase"] ?? "baseline");
$queryTimeout = (int) ($options["query-timeout"] ?? 30000);
$snapshotInstrumentationAcknowledged = isset($options["acknowledge-snapshot-instrumentation"]);

if($snapshotInstrumentationAcknowledged && ($measurement !== "rareSearch" || isset($options["prepare-only"]) || isset($options["cleanup-only"]))) {

    fwrite(STDERR, "Use --acknowledge-snapshot-instrumentation only with a rareSearch measurement, not preparation or cleanup. No database was connected.\n");
    exit(1);

}

if($measurement === "rareSearch" && $rarePhase === "candidate" && !$snapshotInstrumentationAcknowledged) {

    fwrite(STDERR, "Candidate requires explicit --acknowledge-snapshot-instrumentation for the declared V1 to V2 instrumentation change. No database was connected.\n");
    exit(1);

}

if(($measurement !== "rareSearch" && (isset($options["phase"]) || isset($options["baseline-report"]) || isset($options["query-timeout"])))
    || ($measurement === "rareSearch" && (!in_array($rarePhase, ["baseline", "candidate"], true) || $queryTimeout < 1000 || $queryTimeout > 120000 || ($rarePhase === "candidate" && !isset($options["baseline-report"]))))) {

    fwrite(STDERR, "Rare-search phases require baseline/candidate, a 1000–120000 ms query deadline, and a baseline report for candidate only. No database was connected.\n");
    exit(1);

}
$modes = array_filter(["prepare-only", "measure-only", "cleanup-only"], static fn(string $mode): bool => isset($options[$mode]));

if(count($modes) > 1) {

    fwrite(STDERR, "Choose only one mode: --prepare-only, --measure-only or --cleanup-only.\n");
    exit(1);

}

if(isset($options["keep-database"]) && (isset($options["prepare-only"]) || isset($options["cleanup-only"]))) {

    fwrite(STDERR, "Use --keep-database only with a measurement; preparation already keeps its database and cleanup must remove it.\n");
    exit(1);

}

if(!isset($options["prepare-only"]) && !isset($options["cleanup-only"]) && !is_file($helperPath)) {

    fwrite(STDERR, "The cash-cursor measurement helper is missing. No database was created or connected.\n");
    exit(1);

}

$normalizePath = static function(string $path): string {

    if($path === "" || str_contains($path, "\0")) {

        throw new RuntimeException("An artifact path is empty or invalid.");

    }

    $resolved = realpath($path);

    if($resolved !== false) {

        return $resolved;

    }

    $parent = realpath(dirname($path));

    if($parent === false || !is_dir($parent)) {

        throw new RuntimeException("The artifact parent directory does not exist.");

    }

    return $parent.DIRECTORY_SEPARATOR.basename($path);

};

$writeJson = static function(string $path, array $data): void {

    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    $written = file_put_contents($path, $json, LOCK_EX);

    if($written === false || $written !== strlen($json)) {

        throw new RuntimeException("The complete benchmark JSON could not be written: ".$path);

    }

};

try {

    $plannedDatabase = "blapos_testing_cash_cursor_".gmdate("YmdHis")."_".bin2hex(random_bytes(4));
    $manifestPath = $normalizePath((string) ($options["measure-only"] ?? $options["cleanup-only"] ?? $projectRoot."/storage/app/".$plannedDatabase."-manifest.json"));
    $output = $normalizePath((string) ($options["report"] ?? $projectRoot."/storage/app/cash-cursor-scale-report.json"));
    $samePath = PHP_OS_FAMILY === "Windows" ? strcasecmp($manifestPath, $output) === 0 : $manifestPath === $output;

    if($samePath) {

        throw new RuntimeException("Report and manifest must use different artifact paths. No database was connected.");

    }

    if((isset($options["measure-only"]) || isset($options["cleanup-only"])) && !is_file($manifestPath)) {

        throw new RuntimeException("The ownership manifest does not exist. No database was connected.");

    }

}catch(Throwable $exception) {

    fwrite(STDERR, "Benchmark preflight failed: ".$exception->getMessage().PHP_EOL);
    exit(1);

}

if(is_file($projectRoot."/bootstrap/cache/config.php")) {

    fwrite(STDERR, "A cached application configuration must not be used for an isolated database benchmark.\n");
    exit(1);

}
putenv("APP_ENV=testing");
putenv("CACHE_DRIVER=array");
putenv("DB_CONNECTION=mysql");
putenv("DB_DATABASE=blapos_testing");
require $projectRoot."/vendor/autoload.php";
$app = require $projectRoot."/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();
config(["cache.default" => "array", "hashing.bcrypt.rounds" => 4]);
$connectionConfig = config("database.connections.mysql");
$connectionConfig["url"] = null;

if(!in_array($connectionConfig["host"], ["127.0.0.1", "localhost", "::1"], true)) {

    fwrite(STDERR, "This workload requires a loopback MySQL server.\n");
    exit(1);

}
$connectionConfig["database"] = "information_schema";
config(["database.connections.cash_benchmark_admin" => $connectionConfig]);
$admin = DB::connection("cash_benchmark_admin");
$created = false;
$prepared = false;
$manifest = null;

$connect = static function(array $manifest) use ($connectionConfig): void {

    $database = $manifest["database"] ?? "";

    if(!preg_match("/^blapos_testing_cash_cursor_[0-9]{14}_[a-f0-9]{8}\$/D", $database)) {

        throw new RuntimeException("Unexpected disposable database name.");

    }
    $config = $connectionConfig;

    $config["database"] = $database;
    config(["database.default" => "mysql", "database.connections.mysql" => $config]);
    DB::purge("mysql");

    if(DB::connection()->selectOne("SELECT DATABASE() AS db")->db !== $database) {

        throw new RuntimeException("The resolved database does not match the disposable workload.");

    }
    app(TenantCompanyContext::class)->forget();

};

$verify = static function(array $manifest) use ($connect): void {

    $connect($manifest);
    $guard = DB::table("cash_cursor_benchmark_guard")->first();

    if(!$guard || !hash_equals((string) $guard->nonce, (string) ($manifest["nonce"] ?? ""))) {

        throw new RuntimeException("The database ownership guard does not match the manifest.");

    }

};

$cleanup = static function(array $manifest) use ($admin, $verify): void {

    $verify($manifest);
    DB::disconnect("mysql");
    $admin->statement("DROP DATABASE `".$manifest["database"]."`");
    echo "Removed disposable database ".$manifest["database"].PHP_EOL;

};

try {

    if(isset($options["measure-only"]) || isset($options["cleanup-only"])) {

        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $verify($manifest);

        if(isset($options["cleanup-only"])) {

            $cleanup($manifest);
            $manifest["cleaned_up"] = true;
            $writeJson($manifestPath, $manifest);
            exit(0);

        }

    }else {

        $rows = (int) ($options["rows"] ?? 2000000);
        $batch = (int) ($options["batch"] ?? 25000);

        if($rows < 1000 || $rows > 5000000 || $batch < 1000 || $batch > 100000) {

            throw new RuntimeException("Rows must be 1,000–5,000,000 per table; batches 1,000–100,000.");

        }
        $datadir = $admin->selectOne("SELECT @@datadir AS directory")->directory;

        $free = disk_free_space($datadir);

        if($free === false || $free < 10 * 1024 * 1024 * 1024) {

            throw new RuntimeException("At least 10 GiB free in the local MySQL data directory is required.");

        }
        $database = $plannedDatabase;

        $manifest = ["database" => $database, "nonce" => bin2hex(random_bytes(24)), "rows_per_table" => $rows, "batch_size" => $batch, "started_at" => gmdate(DATE_ATOM)];
        $admin->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created = true;
        $connect($manifest);
        echo "Created isolated database {$database}; {$rows} rows per table.".PHP_EOL;
        $migrationCode = Artisan::call("migrate", ["--database" => "mysql", "--force" => true, "--no-interaction" => true]);

        if($migrationCode !== 0) {

            throw new RuntimeException(Artisan::output());

        }
        DB::statement("CREATE TABLE cash_cursor_benchmark_guard (nonce VARCHAR(64) NOT NULL)");
        DB::table("cash_cursor_benchmark_guard")->insert(["nonce" => $manifest["nonce"]]);
        $writeJson($manifestPath, $manifest);
        app(SystemNavigationSeeder::class)->run();
        $provisioning = app(CompanyProvisioningService::class);
        $provisioning->createOrUpdate(["slug" => "cursor-benchmark", "commercial_name" => "Cursor benchmark", "legal_name" => "CURSOR BENCHMARK", "document_number" => "20999999999", "email" => "cursor@example.test"]);
        app(SystemCatalogSyncService::class)->sync();
        $provisioning->enable();
        $provisioning->ensureAdminUser("Cursor benchmark", "cursor@example.test", "benchmark-password");
        $actor = (int) DB::table("users")->where("email", "cursor@example.test")->value("id");
        $mainBranch = (int) DB::table("branches")->value("id");
        $secondBranch = DB::table("branches")->insertGetId(["company_id" => app(TenantCompanyContext::class)->id(), "name" => "Benchmark second branch", "internal_code" => "BENCH-02", "status" => "active"]);
        DB::statement("CREATE TABLE cash_cursor_benchmark_registers (slot INT PRIMARY KEY, register_id BIGINT UNSIGNED, branch_id BIGINT UNSIGNED)");

        for($slot = 0; $slot < 20; $slot++) {

            $branch = $slot < 10 ? $mainBranch : $secondBranch;
            $register = DB::table("cash_registers")->insertGetId(["branch_id" => $branch, "name" => "Benchmark register ".$slot, "code" => "CURSOR-".$slot, "is_main" => false, "status" => "active"]);
            DB::table("cash_cursor_benchmark_registers")->insert(["slot" => $slot, "register_id" => $register, "branch_id" => $branch]);

        }
        $methods = DB::table("payment_methods")->orderBy("id")->limit(5)->pluck("id")->all();

        if(!$methods) throw new RuntimeException("Provisioning did not create payment methods.");
        DB::statement("CREATE TABLE cash_cursor_benchmark_methods (slot INT PRIMARY KEY, method_id BIGINT UNSIGNED)");

        foreach($methods as $slot => $method) DB::table("cash_cursor_benchmark_methods")->insert(["slot" => $slot, "method_id" => $method]);
        $currency = (int) DB::table("currencies")->where("code", "PEN")->value("id");
        $category = (int) DB::table("misc_expense_categories")->value("id");
        $digits = "(SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)";
        $sequence = "SELECT 1+a.n+10*b.n+100*c.n+1000*d.n+10000*e.n AS n FROM {$digits} a CROSS JOIN {$digits} b CROSS JOIN {$digits} c CROSS JOIN {$digits} d CROSS JOIN {$digits} e";
        $seedStart = microtime(true);

        foreach(["cash_sessions", "cash_movements", "misc_expenses"] as $table) {

            for($offset = 0; $offset < $rows; $offset += $batch) {

                $amount = min($batch, $rows - $offset);
                $seed = "SELECT {$offset}+n AS id FROM ({$sequence}) numbers WHERE n <= {$amount}";
                $date = "TIMESTAMPADD(MINUTE,FLOOR((seed.id-1)/20),'2020-01-01 00:00:00')";

                if($table === "cash_sessions") {

                    $status = "CASE WHEN seed.id > ".($rows - 20)." THEN 'open' WHEN MOD(seed.id,997)=0 THEN 'canceled' ELSE 'closed' END";
                    DB::statement("INSERT INTO cash_sessions (id,branch_id,cash_register_id,opened_by,closed_by,opened_at,closed_at,opening_amount,expected_amount,counted_amount,difference_amount,observation,status,created_by) SELECT seed.id,regs.branch_id,regs.register_id,{$actor},IF(seed.id > ".($rows - 20).",NULL,{$actor}),{$date},IF(seed.id > ".($rows - 20).",NULL,TIMESTAMPADD(MINUTE,10,{$date})),0,12.250,12.250,0,CONCAT('Synthetic session ',seed.id),{$status},{$actor} FROM ({$seed}) seed JOIN cash_cursor_benchmark_registers regs ON regs.slot=MOD(seed.id-1,20) ORDER BY seed.id");

                }elseif($table === "cash_movements") {

                    $types = "ELT(1+MOD(seed.id,6),'opening','sale','income','expense','withdrawal','adjustment')";
                    DB::statement("INSERT INTO cash_movements (id,branch_id,cash_session_id,payment_method_id,user_id,movement_type,origin_type,origin_id,amount,reference,note,occurred_at,status,created_by) SELECT seed.id,regs.branch_id,seed.id,methods.method_id,{$actor},{$types},'cursor_benchmark',seed.id,IF(MOD(seed.id,6) IN (3,4),-2.125,12.250),CONCAT('CURSOR-',LPAD(seed.id,10,'0')),'Synthetic cursor benchmark movement',{$date},IF(MOD(seed.id,17)=0,'canceled','active'),{$actor} FROM ({$seed}) seed JOIN cash_cursor_benchmark_registers regs ON regs.slot=MOD(seed.id-1,20) JOIN cash_cursor_benchmark_methods methods ON methods.slot=MOD(seed.id-1,".count($methods).") ORDER BY seed.id");

                }else {

                    $expenseDate = "DATE(TIMESTAMPADD(DAY,FLOOR((seed.id-1)/5000),'2020-01-01'))";
                    DB::statement("INSERT INTO misc_expenses (id,branch_id,cash_session_id,payment_method_id,currency_id,misc_expense_category_id,responsible_user_id,expense_date,reference,concept,amount,description,observation,status,created_by) SELECT seed.id,regs.branch_id,seed.id,methods.method_id,{$currency},{$category},{$actor},{$expenseDate},CONCAT('EXP-',LPAD(seed.id,10,'0')),CONCAT('Synthetic expense ',seed.id),12.125,'Synthetic benchmark detail','Synthetic benchmark observation',IF(MOD(seed.id,19)=0,'canceled','active'),{$actor} FROM ({$seed}) seed JOIN cash_cursor_benchmark_registers regs ON regs.slot=MOD(seed.id-1,20) JOIN cash_cursor_benchmark_methods methods ON methods.slot=MOD(seed.id-1,".count($methods).") ORDER BY seed.id");

                }

                if(($offset + $amount) % 250000 === 0 || $offset + $amount === $rows) echo $table.": ".($offset + $amount)." / {$rows}; elapsed ".round(microtime(true) - $seedStart, 1)."s".PHP_EOL;

            }
            DB::select("ANALYZE TABLE {$table}");

        }
        $manifest += ["actor_id" => $actor, "branch_id" => $mainBranch, "second_branch_id" => $secondBranch, "register_id" => (int) DB::table("cash_cursor_benchmark_registers")->where("slot", 0)->value("register_id"), "payment_method_id" => (int) $methods[0], "seed_seconds" => round(microtime(true) - $seedStart, 3), "prepared_at" => gmdate(DATE_ATOM)];

        foreach(["cash_sessions", "cash_movements", "misc_expenses"] as $table) $manifest["row_counts"][$table] = DB::table($table)->count();
        $writeJson($manifestPath, $manifest);
        $prepared = true;
        echo "Prepared: ".$manifestPath.PHP_EOL;

        if(isset($options["prepare-only"])) exit(0);

    }
    if($measurement === "rareSearch") {

        $manifest["rare_search_phase"] = $rarePhase;
        $manifest["rare_search_query_timeout_ms"] = $queryTimeout;
        $manifest["rare_search_acknowledge_snapshot_instrumentation"] = $snapshotInstrumentationAcknowledged;
        if(isset($options["baseline-report"])) $manifest["rare_search_baseline_report"] = $normalizePath((string) $options["baseline-report"]);

    }

    require $helperPath;

    $report = $measurementClass::run($manifest);
    $writeJson($output, $report);
    echo "Measurement report: ".$output.PHP_EOL;

    if(isset($options["keep-database"])) {

        echo "Kept the owned disposable database for another measurement; use its manifest for the next run or --cleanup-only.".PHP_EOL;
        exit(0);

    }

    $cleanup($manifest);
    $manifest["cleaned_up"] = true;
    $writeJson($manifestPath, $manifest);

}catch(Throwable $exception) {

    fwrite(STDERR, "Benchmark failed: ".$exception->getMessage().PHP_EOL);

    if($created && !$prepared && $manifest) {

        DB::disconnect("mysql");
        $admin->statement("DROP DATABASE `".$manifest["database"]."`");
        fwrite(STDERR, "Removed the incomplete database created by this invocation.\n");

    }
    exit(1);

}
