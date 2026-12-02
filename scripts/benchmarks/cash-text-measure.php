<?php

declare(strict_types=1);

use App\Http\Controllers\System\Finance\{CashMovementController};
use App\Http\Requests\System\Finance\{CashFilterRequest};
use App\Models\System\Organizations\{User};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Finance\{CashCursorPagination, CashMovementService};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use Illuminate\Pagination\{Cursor, Paginator};
use Illuminate\Support\Facades\{Auth, DB, Validator};
use Illuminate\Validation\{ValidationException};

/** Opt-in helper for the owned disposable workload; never bootstraps or selects a tenant. */
final class CashTextScaleMeasurement {

    private const ORACLE = "cash_text_benchmark_oracle";
    private const HITS = "cash_text_benchmark_hits";
    private const PATH = "http://localhost/cashRegisters/movements/list";
    private const SOURCES = [
        "app/Services/System/Finance/CashMovementSearch.php",
        "app/Services/System/Finance/CashMovementService.php",
        "app/Services/System/Finance/CashCursorPagination.php",
        "database/migrations/2024_02_11_223124_create_init_companies_table.php",
    ];

    private int $actorId;
    private int $rows;
    private int $verifiedRequests = 0;
    private int $verifiedRows = 0;

    public static function run(array $manifest): array {

        return (new self($manifest))->measure();

    }

    private function __construct(private readonly array $manifest) {

        $this->actorId = (int) ($manifest["actor_id"] ?? 0);
        $this->rows = (int) ($manifest["rows_per_table"] ?? 0);
        $database = (string) ($manifest["database"] ?? "");
        $connection = DB::connection();
        self::check(PHP_INT_SIZE === 8 && app()->environment("testing"), "Text measurement requires 64-bit PHP in testing.");
        self::check((bool) preg_match("/^blapos_testing_cash_cursor_[0-9]{14}_[a-f0-9]{8}$/D", $database), "Not an owned disposable cash-cursor database.");
        self::check($connection->getDriverName() === "mysql" && in_array($connection->getConfig("host"), ["127.0.0.1", "localhost", "::1"], true), "Text measurement requires loopback MySQL.");
        self::check($connection->getDatabaseName() === $database && $connection->selectOne("SELECT DATABASE() AS db")->db === $database, "Active database differs from the ownership manifest.");
        $nonce = DB::table("cash_cursor_benchmark_guard")->value("nonce");
        self::check(is_string($nonce) && hash_equals($nonce, (string) ($manifest["nonce"] ?? "")), "Disposable database ownership mismatch.");
        self::check($this->actorId > 0 && $this->rows >= 1000, "Missing benchmark actor or row count.");
        $references = CompanyReferenceDataService::forUser($this->actorId);
        self::check($references->allowedBranchIds() === null && $references->allowedCashRegisterIds() === null, "The benchmark actor must be unrestricted.");

    }

    private function measure(): array {

        $started = microtime(true);
        $sources = $this->sourceHashes();
        $fixtures = $this->enrich();
        $oracleStarted = microtime(true);

        try {

            $this->createOracle();
            $oracleSeconds = microtime(true) - $oracleStarted;
            $report = [
                "measured_at" => gmdate(DATE_ATOM), "measurement" => "textSearch", "php_version" => PHP_VERSION,
                "database_version" => DB::selectOne("SELECT VERSION() AS version")->version,
                "innodb_buffer_pool_bytes" => (int) DB::selectOne("SELECT @@innodb_buffer_pool_size AS bytes")->bytes,
                "product_sources_sha256" => $sources,
                "workload" => ["database" => $this->manifest["database"], "rows_per_table" => $this->rows, "row_counts" => $this->manifest["row_counts"] ?? [], "actor_id" => $this->actorId],
                "search_index" => array_map(static fn($row) => (array) $row, DB::select("SHOW INDEX FROM cash_movements")),
                "fixtures" => $fixtures, "oracle_build_seconds" => round($oracleSeconds, 3),
                "methodology" => [
                    "timing" => "Sequential actual listMovements calls, eager relations, projection, signed cursor links and complete bool/data JSON. Query logging is inside hrtime; fixtures, temporary oracle, hit scans, token preparation and EXPLAIN are outside request timing.",
                    "oracle" => "Independent temporary InnoDB projection of original reference/note/current register.name/code/current user.name, retaining separate columns and original collations. Its empty structure and primary ID key are created first; canonical LEFT JOIN rows are copied in autocommit primary-key batches of at most 25000, with no other writers in the owned static fixture database. Idempotent enrichments are committed before the copy. This is not a single-statement or immutable concurrent snapshot. Every filter set is fully scanned with the original parameterized OR LIKE predicate using its primary ID access path, without product candidates, prefixes, generated columns or search builders. All matches are materialized once in a second temporary table with date/ID primary key; expected pages use independent SQL keysets.",
                    "full_match_check" => "Every materialized match is visited in descending date/ID blocks of at most 10000. Counts, exact ID sum and SHA-256 cover the complete matching set, including rare/absent searches without dates. No millions-of-IDs PHP array is retained.",
                    "depth" => "Deep uses the date/ID of the original movement at primary-key floor(rows/2), not OFFSET and not a claim about a filtered percentile. First and deep pages are sampled; available next/previous links are checked in both directions.",
                    "samples" => "Ten completed samples per baseline page and five per text/filter page, with one untimed warm-up per filter/page size. No timeout, cancellation or incomplete sample is converted into a percentile.",
                    "limits" => "Warm sequential local service timings, not HTTP/network/browser/concurrency or an SLA. SQL and binding bytes estimate text size, not wire traffic. PHP 8.1 peak memory is cumulative. The independent small semantic/HTTP regression is a separate workload.",
                    "source_integrity" => "SHA-256 fingerprints of search, movement service, cursor pagination and schema migration are captured before and after the workload. A changed fingerprint rejects the run; hashes are independently revalidatable from the listed repository paths.",
                ],
                "cases" => [], "scenarios" => [],
            ];

            foreach($this->cases($fixtures) as $name => $filters) {

                $caseStarted = microtime(true);
                $this->createHits($filters);
                $audit = $this->auditHits();
                $rareFixtures = ["rareOriginalUnbounded" => "original_rare", "rareNoteUnbounded" => "unique_note", "lateLongNoteUnbounded" => "late_long_note", "digitsSymbolsUnbounded" => "digits_symbols", "nullSessionUnbounded" => "null_session"];

                if(isset($rareFixtures[$name])) {

                    self::check($audit["matched_rows"] === 1 && $audit["id_sum"] === (string) $fixtures[$rareFixtures[$name]]["id"], "A rare full-history fixture is not uniquely matched by the original predicate.");

                }

                if($name === "rareAbsentUnbounded") self::check($audit["matched_rows"] === 0, "The absent rare term unexpectedly matched a row.");

                if($name === "unicodeAccentUnbounded") {

                    $expected = [(string) $fixtures["ascii_fold_note"]["id"], (string) $fixtures["unicode_note"]["id"]];
                    rsort($expected, SORT_NUMERIC);
                    self::check($audit["matched_rows"] === 2 && $this->oraclePage(3, null)["ids"] === $expected, "The accented original-LIKE query must match exactly its Unicode and ASCII note fixtures.");
                    $audit["expected_ids"] = $expected;

                }
                $audit["preparation_seconds"] = round(microtime(true) - $caseStarted, 3);
                $audit["filters"] = $filters;
                $audit["status"] = "completed";
                $report["cases"][$name] = $audit;
                fwrite(STDOUT, "Oracle {$name}: ".$audit["matched_rows"]." complete matches; ".$audit["preparation_seconds"]." s".PHP_EOL);

                foreach([25, 100] as $perPage) {

                    $this->read($filters, $perPage, null);

                    foreach(["first" => null, "deep" => $this->boundary((int) floor($this->rows / 2))] as $depth => $boundary) {

                        $report["scenarios"][] = $this->scenario($name, $depth, $filters, $perPage, $boundary, $name === "baseline" ? 10 : 5);

                    }

                }

            }

            $report["export"] = $this->exports($fixtures, $report["cases"]["commonUnbounded"]["matched_rows"]);
            $report["sampled_requests"] = array_sum(array_column($report["scenarios"], "sample_count"));
            $report["verified_requests"] = $this->verifiedRequests;
            $report["verified_row_occurrences"] = $this->verifiedRows;
            $report["list_invariants"] = ["count_queries" => 0, "offset_queries" => 0, "write_queries" => 0, "maximum_queries_per_request" => 7, "maximum_per_page" => 100, "all_sampled_ids_match_independent_oracle" => true];
            $report["product_sources_sha256_after"] = $this->sourceHashes();
            $report["product_sources_unchanged"] = $sources === $report["product_sources_sha256_after"];
            self::check($report["product_sources_unchanged"], "Product sources changed during the text-search workload; results cannot be attributed to one source version.");
            $report["elapsed_seconds"] = round(microtime(true) - $started, 3);
            $report["process_peak_bytes"] = memory_get_peak_usage(false);

            return $report;

        }finally {

            DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::HITS);
            DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::ORACLE);

        }

    }

    /** Small deterministic enrichments apply only after the ownership checks above. */
    private function enrich(): array {

        $middle = (int) floor($this->rows / 2);
        $fixtures = [
            "original_rare" => ["id" => $middle - 30, "term" => "CURSOR-".str_pad((string) ($middle - 30), 10, "0", STR_PAD_LEFT)],
            "unique_note" => ["id" => $middle - 29, "term" => "BCH-NOTE-UNIQUE-6419"],
            "late_long_note" => ["id" => $middle - 28, "term" => "BCH-LATE-UNIQUE-6420"],
            "digits_symbols" => ["id" => $middle - 27, "term" => "00/007-#42"],
            "null_session" => ["id" => $middle - 26, "term" => "BCH-NULL-SESSION-6422"],
            "unicode_note" => ["id" => $middle - 25, "term" => "CaféNeedle-6423"],
            "ascii_fold_note" => ["id" => $middle - 24, "term" => "CAFENeedle-6423"],
        ];
        $original = DB::table("cash_movements")->find($fixtures["original_rare"]["id"]);
        self::check($original !== null && $original->reference === $fixtures["original_rare"]["term"] && $original->status === "active", "The original rare benchmark row must remain unchanged and active.");
        DB::transaction(function() use ($fixtures): void {

            $changes = [
                "unique_note" => ["note" => $fixtures["unique_note"]["term"]],
                "late_long_note" => ["note" => str_repeat("x", 60000).$fixtures["late_long_note"]["term"]],
                "digits_symbols" => ["reference" => $fixtures["digits_symbols"]["term"]."_%"],
                "null_session" => ["reference" => $fixtures["null_session"]["term"], "cash_session_id" => null],
                "unicode_note" => ["note" => $fixtures["unicode_note"]["term"]." · nota de prueba"],
                "ascii_fold_note" => ["note" => $fixtures["ascii_fold_note"]["term"]." ASCII benchmark note"],
            ];

            foreach($changes as $name => $values) {

                self::check(DB::table("cash_movements")->where("id", $fixtures[$name]["id"])->exists(), "An enrichment target is missing.");
                DB::table("cash_movements")->where("id", $fixtures[$name]["id"])->update($values + ["status" => "active"]);

            }

        });
        $fixtures["late_long_note"]["match_character_offset"] = 60000;
        $fixtures["write_scope"] = "Six original movement rows changed transactionally in the guarded disposable database only; IDs/counts/dates and the original rare reference are preserved. Two notes distinguish accented Unicode from ASCII data while an accented query must match both under the original collation. These enrichments remain until the owning runner drops its database.";

        return $fixtures;

    }

    private function createOracle(): void {

        $connection = DB::connection();
        self::check($connection->transactionLevel() === 0 && !$connection->getPdo()->inTransaction(), "Oracle copying requires no active transaction after committed fixture enrichment.");
        self::check((int) $connection->selectOne("SELECT @@autocommit AS enabled")->enabled === 1, "Oracle copying requires autocommit; session settings will not be changed.");
        $projection = "SELECT m.id, m.branch_id, m.cash_session_id, m.payment_method_id, m.user_id, m.movement_type, m.reference, m.note, m.occurred_at, m.status, s.cash_register_id, r.name AS register_name, r.code AS register_code, u.name AS user_name FROM cash_movements m LEFT JOIN cash_sessions s ON s.id=m.cash_session_id LEFT JOIN cash_registers r ON r.id=s.cash_register_id LEFT JOIN users u ON u.id=m.user_id";
        DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::ORACLE);
        DB::statement("CREATE TEMPORARY TABLE ".self::ORACLE." ENGINE=InnoDB AS ".$projection." WHERE 1=0");
        DB::statement("ALTER TABLE ".self::ORACLE." ADD PRIMARY KEY (id)");
        $started = microtime(true);
        $copied = 0;

        for($start = 1; $start <= $this->rows; $start += 25000) {

            $end = min($this->rows + 1, $start + 25000);
            self::check($connection->transactionLevel() === 0 && !$connection->getPdo()->inTransaction(), "An unexpected transaction would retain locks across oracle batches.");
            $copied += $connection->affectingStatement("INSERT INTO ".self::ORACLE." ".$projection." WHERE m.id >= ? AND m.id < ?", [$start, $end]);
            self::check($connection->transactionLevel() === 0 && !$connection->getPdo()->inTransaction(), "The oracle batch did not finish its autocommit statement.");

            if(($end - 1) % 250000 === 0 || $end - 1 === $this->rows) {

                fwrite(STDOUT, "Oracle projection: {$copied} / {$this->rows}; batches <=25000; elapsed ".round(microtime(true) - $started, 1)." s; PHP memory ".memory_get_usage(false)." bytes".PHP_EOL);

            }

        }

        self::check($copied === $this->rows && (int) DB::table(self::ORACLE)->count() === $this->rows, "The independent static-fixture oracle projection is incomplete.");

    }

    private function cases(array $fixtures): array {

        $row = DB::table(self::ORACLE)->find($fixtures["original_rare"]["id"]);
        $day = substr((string) $row->occurred_at, 0, 10);
        $common = ["search" => "CURSOR-"];

        return [
            "baseline" => [],
            "rareOriginalUnbounded" => ["search" => $fixtures["original_rare"]["term"]],
            "commonUnbounded" => $common,
            "dateFilter" => $common + ["date_from" => $day, "date_to" => $day],
            "registerFilter" => $common + ["cash_register_id" => (int) $row->cash_register_id],
            "branchFilter" => $common + ["branch_id" => (int) $row->branch_id],
            "methodFilter" => $common + ["payment_method_id" => (int) $row->payment_method_id],
            "typeFilter" => $common + ["movement_type" => (string) $row->movement_type],
            "userFilter" => $common + ["user_id" => (int) $row->user_id],
            "sessionFilter" => $common + ["cash_session_id" => (int) $row->cash_session_id],
            "combinedFilters" => $common + ["date_from" => $day, "date_to" => $day, "cash_register_id" => (int) $row->cash_register_id, "branch_id" => (int) $row->branch_id, "payment_method_id" => (int) $row->payment_method_id, "movement_type" => (string) $row->movement_type, "user_id" => (int) $row->user_id],
            "currentRegisterName" => ["search" => (string) $row->register_name],
            "currentRegisterCode" => ["search" => (string) $row->register_code],
            "currentActorName" => ["search" => (string) $row->user_name],
            "rareNoteUnbounded" => ["search" => $fixtures["unique_note"]["term"]],
            "digitsSymbolsUnbounded" => ["search" => $fixtures["digits_symbols"]["term"]],
            "nullSessionUnbounded" => ["search" => $fixtures["null_session"]["term"]],
            "rareAbsentUnbounded" => ["search" => "BCH-NO-SUCH-TEXT-839120"],
            "unicodeAccentUnbounded" => ["search" => $fixtures["unicode_note"]["term"]],
            "lateLongNoteUnbounded" => ["search" => $fixtures["late_long_note"]["term"]],
        ];

    }

    private function createHits(array $filters): void {

        $where = ["status = 'active'"];
        $bindings = [];

        foreach(["branch_id", "cash_session_id", "cash_register_id", "payment_method_id", "user_id", "movement_type"] as $field) {

            if(!empty($filters[$field])) {

                $where[] = $field." = ?";
                $bindings[] = $filters[$field];

            }

        }

        if(!empty($filters["search"])) {

            $where[] = "(reference LIKE ? OR note LIKE ? OR register_name LIKE ? OR register_code LIKE ? OR user_name LIKE ?)";
            array_push($bindings, ...array_fill(0, 5, "%".$filters["search"]."%"));

        }

        foreach(["date_from" => [">=", " 00:00:00"], "date_to" => ["<=", " 23:59:59"]] as $field => [$operator, $suffix]) {

            if(!empty($filters[$field])) {

                $where[] = "occurred_at {$operator} ?";
                $bindings[] = $filters[$field].$suffix;

            }

        }

        DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::HITS);
        DB::statement("CREATE TEMPORARY TABLE ".self::HITS." (id BIGINT UNSIGNED NOT NULL, occurred_at DATETIME NOT NULL, PRIMARY KEY (occurred_at,id), UNIQUE KEY hit_id (id)) ENGINE=InnoDB");
        DB::insert("INSERT INTO ".self::HITS." (id,occurred_at) SELECT id,occurred_at FROM ".self::ORACLE." FORCE INDEX (PRIMARY) WHERE ".implode(" AND ", $where), $bindings);

    }

    private function auditHits(): array {

        $digest = hash_init("sha256");
        $count = 0;
        $sum = 0;
        $boundary = null;

        do {

            $rows = $this->oraclePage(10000, $boundary, false, false)["rows"];

            foreach($rows as $row) {

                $count++;
                $sum += (int) $row->id;
                hash_update($digest, $row->id."|".$row->occurred_at."\n");

            }

            $last = $rows ? $rows[count($rows) - 1] : null;
            $boundary = $last === null ? null : ["id" => (string) $last->id, "date" => (string) $last->occurred_at];

        }while(count($rows) === 10000);

        $sqlCount = (int) DB::table(self::HITS)->count();
        self::check($count === $sqlCount, "Full independent hit scan missed or duplicated rows.");

        return ["matched_rows" => $count, "id_sum" => (string) $sum, "date_id_sha256" => hash_final($digest), "maximum_php_block_rows" => 10000];

    }

    private function oraclePage(int $perPage, ?array $boundary, bool $previous = false, bool $extra = true): array {

        $where = "";
        $bindings = [];
        $direction = $previous ? "ASC" : "DESC";

        if($boundary !== null) {

            $operator = $previous ? ">" : "<";
            $where = " WHERE (occurred_at {$operator} ? OR (occurred_at = ? AND id {$operator} ?))";
            $bindings = [$boundary["date"], $boundary["date"], $boundary["id"]];

        }

        $rows = DB::select("SELECT id,occurred_at FROM ".self::HITS." FORCE INDEX (PRIMARY)".$where." ORDER BY occurred_at {$direction}, id {$direction} LIMIT ".($perPage + ($extra ? 1 : 0)), $bindings);
        $more = $extra && count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);

        if($previous) $rows = array_reverse($rows);

        return ["rows" => $rows, "ids" => array_map(static fn($row) => (string) $row->id, $rows), "has_next" => $previous ? $boundary !== null && count($rows) > 0 : $more, "has_previous" => $previous ? $more : $boundary !== null && count($rows) > 0];

    }

    private function scenario(string $name, string $depth, array $filters, int $perPage, ?array $boundary, int $sampleCount): array {

        $token = $boundary === null ? null : CashCursorPagination::encode(new Cursor(["occurred_at" => $boundary["date"], "id" => $boundary["id"]], true), "movements", $filters, $perPage, $this->actorId);
        $oracle = $this->oraclePage($perPage, $boundary);
        $samples = [];
        $first = null;

        for($sample = 0; $sample < $sampleCount; $sample++) {

            $result = $this->read($filters, $perPage, $token);
            $this->verify($result, $oracle, $perPage);
            $samples[] = $result["metrics"];
            $first ??= $result;

        }

        $navigation = [];

        if($first["payload"]["next_cursor"] !== null) {

            $next = $this->read($filters, $perPage, $first["payload"]["next_cursor"]);
            $this->verify($next, $this->oraclePage($perPage, $first["bounds"][1]), $perPage);
            $navigation["next"] = ["metrics" => $next["metrics"], "ids_sha256" => hash("sha256", implode("\n", $this->ids($next["payload"])))];

            if($next["payload"]["prev_cursor"] !== null) {

                $back = $this->read($filters, $perPage, $next["payload"]["prev_cursor"]);
                $this->verify($back, $this->oraclePage($perPage, $next["bounds"][0], true), $perPage);
                self::check($this->ids($back["payload"]) === $this->ids($first["payload"]), "Next/previous did not restore the sampled page.");
                $navigation["previous"] = ["metrics" => $back["metrics"], "restored_page" => true];

            }

        }

        $times = array_column($samples, "elapsed_ms");
        $queryCounts = array_column($samples, "query_count");
        $result = [
            "entity" => "movements", "name" => $name, "depth" => $depth, "filters" => $filters, "per_page" => $perPage,
            "boundary" => $boundary, "sample_count" => count($samples), "samples" => $samples,
            "p50_ms" => self::percentile($times, 0.5), "p95_ms" => self::percentile($times, 0.95), "minimum_ms" => min($times), "maximum_ms" => max($times),
            "query_count_min" => min($queryCounts), "query_count_max" => max($queryCounts), "returned_rows" => count($oracle["ids"]),
            "ids_sha256" => hash("sha256", implode("\n", $oracle["ids"])), "has_next_page" => $first["payload"]["has_next_page"], "has_previous_page" => $first["payload"]["has_previous_page"],
            "primary_query" => $first["primary"], "navigation" => $navigation,
        ];

        if($depth === "first" && $perPage === 25) $result["primary_query"]["explain"] = array_map(static fn($row) => (array) $row, DB::select("EXPLAIN ".$first["primary"]["sql"], $first["primary"]["bindings"]));

        fwrite(STDOUT, "Measured movements/{$name}/{$depth}/{$perPage}: {$sampleCount} complete samples; p95 ".$result["p95_ms"]." ms".PHP_EOL);

        return $result;

    }

    private function read(array $filters, int $perPage, ?string $token): array {

        Paginator::currentPathResolver(static fn() => self::PATH);
        gc_collect_cycles();
        $connection = DB::connection();
        $wasLogging = $connection->logging();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        $memory = memory_get_usage(false);
        $started = hrtime(true);

        try {

            $page = app(CashMovementService::class)->listMovements($filters, $perPage, $this->actorId, $token);
            $payload = $page->toArray();
            $body = json_encode(["bool" => true, "data" => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $elapsed = (hrtime(true) - $started) / 1000000;
            $retained = memory_get_usage(false) - $memory;
            $queries = $connection->getQueryLog();

        }finally {

            $connection->disableQueryLog();
            $connection->flushQueryLog();
            if($wasLogging) $connection->enableQueryLog();

        }

        $primary = null;
        $sqlBytes = 0;

        foreach($queries as $query) {

            self::check((bool) preg_match("/^\s*select\b/i", $query["query"]), "A measured list request issued a non-SELECT statement.");
            self::check(!preg_match("/\bcount\s*\(/i", $query["query"]), "COUNT found in a measured list request.");
            self::check(!preg_match("/\boffset\b/i", $query["query"]), "OFFSET found in a measured list request.");
            $sqlBytes += strlen($query["query"]) + strlen(json_encode($query["bindings"], JSON_THROW_ON_ERROR));

            if($primary === null && str_contains($query["query"], "`cash_movements`")) {

                $primary = ["sql" => $query["query"], "bindings" => $query["bindings"]];
                self::check((bool) preg_match("/\blimit\s+".($perPage + 1)."\s*$/i", $query["query"]), "Primary request must fetch exactly per_page + 1 rows.");

            }

        }

        self::check($primary !== null && count($queries) <= 7, "Missing list SELECT or more than seven measured queries.");
        $bounds = [];

        foreach([$page->getCollection()->first(), $page->getCollection()->last()] as $item) {

            $bounds[] = $item === null ? null : ["id" => (string) $item->getRawOriginal("id"), "date" => (string) $item->getRawOriginal("occurred_at")];

        }

        return ["payload" => $payload, "bounds" => $bounds, "primary" => $primary, "metrics" => [
            "elapsed_ms" => round($elapsed, 3), "query_count" => count($queries), "sql_time_ms" => round(array_sum(array_column($queries, "time")), 3),
            "response_bytes" => strlen($body), "query_text_and_binding_bytes" => $sqlBytes, "retained_memory_delta_bytes" => $retained, "process_peak_bytes" => memory_get_peak_usage(false),
        ]];

    }

    /** Exercise the actual controller stream, including the service's MAX, guard and batches. */
    private function exports(array $fixtures, int $commonCount): array {

        $guard = Auth::guard();
        $previousUser = $guard->user();
        $guard->setUser(User::query()->setEagerLoads([])->findOrFail($this->actorId));
        $limit = max(100, (int) CompanySettingService::value("reports", "export_max_rows", 25000));
        $report = ["limit" => $limit, "common_matches" => $commonCount, "method" => "Actual controller and CSV callback, without HTTP middleware; five completed samples. The rare CSV is a single expected row; the common report must be rejected before streaming. No export limit is changed."];

        try {

            foreach(["rareOriginalUnbounded" => $fixtures["original_rare"]["term"], "commonUnbounded" => "CURSOR-"] as $name => $term) {

                if($name === "commonUnbounded" && $commonCount <= $limit) {

                    $report[$name] = ["status" => "not_applicable", "detail" => "This smaller workload does not exceed the unchanged export limit."];

                    continue;

                }

                $request = CashFilterRequest::create("/cashRegisters/movements/export", "GET", ["filter" => ["search" => $term]]);
                $validator = Validator::make($request->all(), $request->rules());
                $validator->validate();
                $request->setValidator($validator);
                $samples = [];
                $firstQueries = [];

                for($sample = 0; $sample < 5; $sample++) {

                    $connection = DB::connection();
                    $wasLogging = $connection->logging();
                    $connection->flushQueryLog();
                    $connection->enableQueryLog();
                    $started = hrtime(true);
                    $bytes = 0;
                    $csvDigest = null;
                    $validation = null;
                    $elapsed = null;

                    try {

                        $response = app(CashMovementController::class)->export($request);
                        self::check($name !== "commonUnbounded", "A report beyond the unchanged export limit was accepted.");
                        ob_start();

                        try {

                            $response->sendContent();
                            $csv = (string) ob_get_contents();
                            $elapsed = (hrtime(true) - $started) / 1000000;

                        }finally {

                            ob_end_clean();

                        }

                        $bytes = strlen($csv);
                        $csvDigest = hash("sha256", $csv);
                        $lines = preg_split('/\r?\n/', rtrim(substr($csv, 3), "\r\n"));
                        self::check(str_starts_with($csv, "\xEF\xBB\xBF") && count($lines) === 2, "The rare full-history CSV must contain its BOM, header and exactly one data row.");
                        $fields = str_getcsv($lines[1], ";");
                        self::check(($fields[5] ?? null) === $term, "The rare CSV contains a different original reference.");

                    }catch(ValidationException $exception) {

                        $elapsed = (hrtime(true) - $started) / 1000000;
                        self::check($name === "commonUnbounded" && $exception->status === 422 && isset($exception->errors()["filter"]), "Unexpected export validation failure.");
                        $validation = $exception->errors();

                    }finally {

                        $elapsed ??= (hrtime(true) - $started) / 1000000;
                        $queries = $connection->getQueryLog();
                        $connection->disableQueryLog();
                        $connection->flushQueryLog();
                        if($wasLogging) $connection->enableQueryLog();

                    }

                    foreach($queries as $query) {

                        self::check((bool) preg_match("/^\s*select\b/i", $query["query"]) && !preg_match("/\boffset\b/i", $query["query"]), "An export issued a write or OFFSET.");

                    }

                    if($name === "commonUnbounded") {

                        self::check($validation !== null && $bytes === 0, "The broad report must fail before emitting CSV bytes.");
                        $guardQueries = array_filter($queries, static fn($query) => preg_match("/\bcount\s*\(/i", $query["query"]));
                        self::check(count($guardQueries) === 1 && str_contains(array_values($guardQueries)[0]["query"], "limit ".($limit + 1)), "The export limit check must count a bounded candidate set.");

                    }

                    $samples[] = ["elapsed_ms" => round($elapsed, 3), "query_count" => count($queries), "sql_time_ms" => round(array_sum(array_column($queries, "time")), 3), "csv_bytes" => $bytes, "csv_sha256" => $csvDigest, "validation_status" => $validation === null ? null : 422];
                    if($sample === 0) $firstQueries = array_map(static fn($query) => ["sql" => $query["query"], "bindings" => $query["bindings"]], $queries);

                }

                $times = array_column($samples, "elapsed_ms");
                $report[$name] = ["status" => "completed", "filters" => ["search" => $term], "sample_count" => count($samples), "p50_ms" => self::percentile($times, 0.5), "p95_ms" => self::percentile($times, 0.95), "samples" => $samples, "queries" => $firstQueries];
                fwrite(STDOUT, "Measured export/{$name}: five complete samples; p95 ".$report[$name]["p95_ms"]." ms".PHP_EOL);

            }

            return $report;

        }finally {

            if($previousUser === null) $guard->forgetUser();
            else $guard->setUser($previousUser);

        }

    }

    private function verify(array $result, array $oracle, int $perPage): void {

        $payload = $result["payload"];
        $ids = $this->ids($payload);
        self::check($ids === $oracle["ids"], "Service IDs differ from the full independent original-LIKE oracle.");
        self::check($payload["pagination_type"] === "cursor" && $payload["per_page"] === $perPage && $payload["count"] === count($ids), "Cursor size/count contract changed.");
        self::check($payload["has_next_page"] === $oracle["has_next"] && $payload["has_previous_page"] === $oracle["has_previous"], "Cursor availability differs from the independent keyset oracle.");
        self::check(count($ids) === count(array_unique($ids)), "A returned page contains duplicate IDs.");

        foreach(["total", "current_page", "last_page", "from", "to"] as $key) self::check(!array_key_exists($key, $payload), "Numbered pagination leaked into cursor output.");

        foreach(["next", "prev"] as $direction) {

            $url = $payload[$direction."_page_url"];
            $token = $payload[$direction."_cursor"];
            self::check(($url === null) === ($token === null), "Cursor URL/token presence differs.");

            if($url !== null) {

                parse_str((string) parse_url($url, PHP_URL_QUERY), $parameters);
                self::check(($parameters["cursor"] ?? null) === $token && (int) ($parameters["per_page"] ?? 0) === $perPage && !isset($parameters["page"]), "Cursor link lost its token/size or added OFFSET pagination.");

            }

        }

        $this->verifiedRequests++;
        $this->verifiedRows += count($ids);

    }

    private function boundary(int $id): array {

        $row = DB::table(self::ORACLE)->find($id);
        self::check($row !== null, "The primary-key deep boundary is missing.");

        return ["id" => (string) $row->id, "date" => (string) $row->occurred_at];

    }

    private function ids(array $payload): array {

        return array_map(static fn($row) => (string) $row["id"], $payload["data"]);

    }

    private function sourceHashes(): array {

        $hashes = [];

        foreach(self::SOURCES as $path) {

            $hash = hash_file("sha256", base_path($path));
            self::check(is_string($hash), "Could not fingerprint benchmark source: ".$path);
            $hashes[$path] = $hash;

        }

        return $hashes;

    }

    private static function percentile(array $values, float $percentile): float {

        sort($values, SORT_NUMERIC);

        return $values[max(0, (int) ceil(count($values) * $percentile) - 1)];

    }

    private static function check(bool $condition, string $message): void {

        if(!$condition) throw new RuntimeException($message);

    }

}
