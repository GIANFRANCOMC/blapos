<?php

declare(strict_types=1);

use App\Models\System\Finance\{CashSession};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Finance\{CashCursorPagination, CashMovementService, CashSessionService, MiscExpenseService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Pagination\{Cursor, Paginator};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};

/** Read-only measurements; bootstrap and disposable-database ownership belong to cash-cursor-scale.php. */
final class CashCursorScaleMeasurement {

    private const ENTITIES = [
        "sessions" => ["table" => "cash_sessions", "date" => "opened_at", "path" => "/cashRegisters/sessions/list"],
        "movements" => ["table" => "cash_movements", "date" => "occurred_at", "path" => "/cashRegisters/movements/list"],
        "miscExpenses" => ["table" => "misc_expenses", "date" => "expense_date", "path" => "/cashRegisters/miscExpenses/list"],
    ];

    private const SOURCES = [
        "app/Services/System/Finance/CashSessionService.php",
        "app/Services/System/Finance/CashMovementService.php",
        "app/Services/System/Finance/MiscExpenseService.php",
        "app/Services/System/Finance/CashMovementSearch.php",
        "app/Services/System/Finance/CashCursorPagination.php",
        "app/Services/System/Finance/CashCursorPaginator.php",
        "app/Services/System/Finance/CashSessionProjection.php",
        "app/Services/System/Finance/CashRegisterAccess.php",
        "app/Services/System/Base/CompanyReferenceDataService.php",
        "app/Services/System/Organizations/AccessScopeService.php",
        "app/Models/System/Finance/CashSession.php",
        "app/Models/System/Finance/CashSessionPayment.php",
        "app/Models/System/Finance/CashMovement.php",
        "app/Models/System/Finance/MiscExpense.php",
        "app/Models/System/Finance/CashRegister.php",
        "app/Models/System/Finance/PaymentMethod.php",
        "app/Models/System/Finance/MiscExpenseCategory.php",
        "app/Models/System/Organizations/User.php",
        "app/Models/System/Organizations/Branch.php",
        "app/Models/System/General/Currency.php",
        "database/migrations/2024_02_11_223124_create_init_companies_table.php",
        "database/migrations/2026_07_14_000001_create_expenses_industries_and_quotations_tables.php",
    ];

    private array $manifest;

    private int $actorId;

    private int $rows;

    private int $checkedRequests = 0;

    private int $checkedIds = 0;

    public static function run(array $manifest): array {

        return (new self($manifest))->measure();

    }

    private function __construct(array $manifest) {

        $this->manifest = $manifest;
        $this->actorId = (int) ($manifest["actor_id"] ?? 0);
        $this->rows = (int) ($manifest["rows_per_table"] ?? 0);
        $database = (string) ($manifest["database"] ?? "");

        self::check(PHP_INT_SIZE === 8, "This measurement requires 64-bit PHP.");
        self::check((bool) preg_match("/^blapos_testing_cash_cursor_[0-9]{14}_[a-f0-9]{8}\$/D", $database), "Not a disposable cash-cursor database.");
        self::check(DB::connection()->getDatabaseName() === $database, "The active connection does not match the manifest.");
        $guard = DB::table("cash_cursor_benchmark_guard")->value("nonce");
        self::check(is_string($guard) && hash_equals($guard, (string) ($manifest["nonce"] ?? "")), "Disposable database ownership mismatch.");
        self::check($this->actorId > 0 && $this->rows >= 100, "Missing workload actor or row count.");
        $references = CompanyReferenceDataService::forUser($this->actorId);
        self::check($references->allowedBranchIds() === null && $references->allowedCashRegisterIds() === null, "The workload actor must be an unrestricted real administrator.");

    }

    private function measure(): array {

        $started = microtime(true);
        $sources = $this->sourceHashes();
        $environment = $this->environment();
        $report = [
            "measured_at" => gmdate(DATE_ATOM), "php_version" => PHP_VERSION,
            "database_version" => $environment["database_version"], "environment" => $environment,
            "product_sources_sha256" => $sources,
            "workload" => ["rows_per_table" => $this->rows, "row_counts" => $this->manifest["row_counts"] ?? [], "actor_id" => $this->actorId],
            "methodology" => [
                "execution" => "Sequential calls to actual scoped list services, including Eloquent relations, projection, signed links and complete JSON serialization; no HTTP, browser, network or concurrent-load measurement.",
                "cache" => "One unmeasured warm-up per entity; repeated calls share the same PHP process and reference caches. Database buffer caches are not flushed.",
                "depth" => "Boundaries are fetched by primary key and sealed with CashCursorPagination::encode. 50%/90% describe descending unfiltered ID position, not filtered result percentiles. No OFFSET lookup is used.",
                "timing" => "hrtime covers service execution, DTO conversion and response-body JSON encoding. Query logging is enabled in that interval. Oracle, token preparation, plans and full SQL sweep are outside request timings.",
                "bytes" => "response_bytes is the uncompressed JSON body length. query_text_and_binding_bytes estimates SQL text plus JSON-encoded bindings, not database protocol traffic.",
                "memory" => "retained_memory_delta_bytes is memory_get_usage(false) after materializing the page/body/log minus before; process_peak_bytes is cumulative process peak because PHP 8.1 cannot reset it per request.",
                "oracle" => "Independent parameterized SQL for filter predicates and date/ID boundaries. Outside request timing, oracle-only FORCE INDEX selects a migration-defined access path because its ID-only projection can otherwise get a different plan from the full production DTO query. No production index hint or service query builder is reused to derive expected IDs.",
                "coverage" => "API date/ID cursor pages are sampled. A separate raw SQL primary-key-descending sweep visits every seeded row and verifies contiguous IDs, nonincreasing seeded dates, count, sum and SHA-256. This does not claim a complete API or date/ID-index walk.",
                "text_search" => "Unbounded text scenarios use common terms; selective terms are sampled with a date filter. Rare unbounded contains searches are not sampled in this workload; see the separate textSearch run for its completed samples and percentiles.",
                "indexes" => "Migrations define the schema. SHOW INDEX records actual indexes and cardinality as evidence; this measurement does not inspect compatibility, reconcile coverage or apply DDL.",
                "source_integrity" => "SHA-256 fingerprints are captured before and after measurement, including list services, search, cursor DTO, projection, related models, access logic and both schema migrations. A changed fingerprint rejects the run; hashes are independently revalidatable from the listed repository paths.",
            ],
            "coverage_limits" => [
                "rare_unbounded_text_search" => [
                    "status" => "not_sampled_in_this_workload", "completed_samples" => 0, "p50_ms" => null, "p95_ms" => null,
                    "detail" => "This cursor workload samples common unbounded terms and selective date-bounded terms. See the separate textSearch run for rare unbounded contains searches.",
                ],
            ],
            "scenarios" => [],
        ];

        foreach(array_keys(self::ENTITIES) as $entity) {

            $this->read($entity, [], 25, null);
            $depths = ["first" => null, "50percent" => (int) floor($this->rows / 2), "90percent" => max(1, (int) floor($this->rows / 10)), "nearEnd" => 100];

            foreach($depths as $depth => $pivotId) {

                foreach([25, 100] as $perPage) {

                    $report["scenarios"][] = $this->scenario($entity, "baseline", $depth, [], $perPage, $pivotId, 30);

                }

            }

            foreach($this->filterCases($entity) as $name => $case) {

                foreach([25, 100] as $perPage) {

                    $report["scenarios"][] = $this->scenario($entity, $name, "filterSample", $case["filters"], $perPage, $case["pivot"], 5);

                }

            }

            $report["navigation"][$entity] = $this->navigation($entity);

            $report["empty"][$entity] = $this->emptyPage($entity);

        }

        $report["cursor_validation"] = $this->invalidCursors();

        $report["export"] = $this->exportCheck();
        $report["full_sql_sweep"] = $this->sweep();
        $report["sampled_requests"] = array_sum(array_column($report["scenarios"], "sample_count"));
        $report["verified_api_requests"] = $this->checkedRequests;
        $report["verified_api_row_occurrences"] = $this->checkedIds;
        $report["list_invariants"] = ["count_queries" => 0, "offset_queries" => 0, "maximum_per_page" => 100, "all_sampled_ids_match_independent_oracle" => true];
        $report["product_sources_sha256_after"] = $this->sourceHashes();
        $report["product_sources_unchanged"] = $sources === $report["product_sources_sha256_after"];
        self::check($report["product_sources_unchanged"], "Product sources changed during the cursor workload; results cannot be attributed to one source version.");
        $report["elapsed_seconds"] = round(microtime(true) - $started, 3);
        $report["process_peak_bytes"] = memory_get_peak_usage(false);

        return $report;

    }

    private function environment(): array {

        $settings = DB::selectOne("SELECT VERSION() AS version, @@version_comment AS version_comment, @@innodb_buffer_pool_size AS innodb_buffer_pool_size");

        $tables = [];

        foreach(self::ENTITIES as $definition) {

            $table = $definition["table"];
            $rows = array_map(static fn($row): array => (array) $row, DB::select("SHOW INDEX FROM `{$table}`"));
            $tables[$table] = [
                "index_count" => count(array_unique(array_column($rows, "Key_name"))),
                "index_column_count" => count($rows), "indexes" => $rows,
            ];

        }

        return [
            "database_version" => (string) $settings->version, "version_comment" => (string) $settings->version_comment,
            "innodb_buffer_pool_size_bytes" => (int) $settings->innodb_buffer_pool_size,
            "tables" => $tables,
        ];

    }

    private function filterCases(string $entity): array {

        $middle = (int) floor($this->rows / 2);
        $date = substr($this->boundary($entity, $middle)["date"], 0, 10);
        $window = ["date_from" => $date, "date_to" => $date];
        $branch = (int) $this->manifest["branch_id"];
        $register = (int) $this->manifest["register_id"];

        return match($entity) {
            "sessions" => [
                "register" => ["filters" => ["cash_register_id" => $register], "pivot" => $middle],
                "branch" => ["filters" => ["branch_id" => $branch], "pivot" => $middle],
                "date" => ["filters" => $window, "pivot" => $middle],
                "statusClosed" => ["filters" => ["status" => "closed"], "pivot" => $middle],
                "statusCanceled" => ["filters" => ["status" => "canceled"], "pivot" => null],
                "statusOpen" => ["filters" => ["status" => "open"], "pivot" => null],
                "searchRegisterUnbounded" => ["filters" => ["search" => "Benchmark register 0"], "pivot" => null],
                "combined" => ["filters" => $window + ["cash_register_id" => $register, "branch_id" => $branch, "status" => "closed"], "pivot" => $middle],
            ],
            "movements" => [
                "register" => ["filters" => ["cash_register_id" => $register], "pivot" => $middle],
                "paymentMethod" => ["filters" => ["payment_method_id" => (int) $this->manifest["payment_method_id"]], "pivot" => $middle],
                "type" => ["filters" => ["movement_type" => "expense"], "pivot" => $middle],
                "date" => ["filters" => $window, "pivot" => $middle],
                "search" => ["filters" => $window + ["search" => "CURSOR-"], "pivot" => $middle],
                "searchSelective" => ["filters" => $window + ["search" => "CURSOR-".str_pad((string) max(1, $middle - 30), 10, "0", STR_PAD_LEFT)], "pivot" => null],
                "searchCommonUnbounded" => ["filters" => ["search" => "CURSOR-"], "pivot" => null],
                "combined" => ["filters" => $window + ["cash_register_id" => $register, "branch_id" => $branch, "payment_method_id" => (int) $this->manifest["payment_method_id"]], "pivot" => $middle],
            ],
            "miscExpenses" => [
                "statusActive" => ["filters" => ["status" => "active"], "pivot" => $middle],
                "statusCanceled" => ["filters" => ["status" => "canceled"], "pivot" => $middle],
                "branch" => ["filters" => ["branch_id" => $branch], "pivot" => $middle],
                "date" => ["filters" => $window, "pivot" => $middle],
                "word" => ["filters" => $window + ["word" => "Synthetic expense"], "pivot" => $middle],
                "wordSelective" => ["filters" => $window + ["word" => "EXP-".str_pad((string) max(1, $middle - 30), 10, "0", STR_PAD_LEFT)], "pivot" => null],
                "wordCommonUnbounded" => ["filters" => ["word" => "Synthetic expense"], "pivot" => null],
                "combined" => ["filters" => $window + ["branch_id" => $branch, "status" => "active", "word" => "Synthetic"], "pivot" => $middle],
            ],
        };

    }

    private function scenario(string $entity, string $name, string $depth, array $filters, int $perPage, ?int $pivotId, int $sampleCount): array {

        $boundary = $pivotId === null ? null : $this->boundary($entity, $pivotId);
        $token = $boundary === null ? null : $this->token($entity, $filters, $perPage, $boundary);
        $oracle = $this->oracle($entity, $filters, $perPage, $boundary);
        $samples = [];
        $first = null;

        for($sample = 0; $sample < $sampleCount; $sample++) {

            $result = $this->read($entity, $filters, $perPage, $token);
            $this->verify($result, $oracle, $perPage);
            $samples[] = $result["metrics"];
            $first ??= $result;

        }

        $times = array_column($samples, "elapsed_ms");

        $queryCounts = array_column($samples, "query_count");
        $ids = $this->ids($first["payload"]);
        $result = [
            "entity" => $entity, "name" => $name, "depth" => $depth, "per_page" => $perPage,
            "filters" => $filters, "boundary_id" => $pivotId, "boundary_date" => $boundary["date"] ?? null,
            "samples" => $samples, "sample_count" => count($samples),
            "p50_ms" => self::percentile($times, 0.5), "p95_ms" => self::percentile($times, 0.95),
            "minimum_ms" => min($times), "maximum_ms" => max($times),
            "query_count_min" => min($queryCounts), "query_count_max" => max($queryCounts),
            "returned_rows" => count($ids), "first_id" => $ids[0] ?? null, "last_id" => $ids ? $ids[count($ids) - 1] : null,
            "ids_sha256" => hash("sha256", implode("\n", $ids)),
            "oracle_index_hint" => $oracle["index_hint"],
            "has_next_page" => $first["payload"]["has_next_page"], "has_previous_page" => $first["payload"]["has_previous_page"],
            "primary_query" => $this->plan($first["primary"]),
        ];
        fwrite(STDOUT, "Measured {$entity}/{$name}/{$depth}/{$perPage}: ".count($samples)." samples; p95 ".$result["p95_ms"]." ms".PHP_EOL);

        return $result;

    }

    private function read(string $entity, array $filters, int $perPage, ?string $token): array {

        Paginator::currentPathResolver(fn() => "http://localhost".self::ENTITIES[$entity]["path"]);
        gc_collect_cycles();
        $connection = DB::connection();
        $wasLogging = $connection->logging();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        $memory = memory_get_usage(false);
        $started = hrtime(true);

        try {

            $page = match($entity) {
                "sessions" => app(CashSessionService::class)->listSessions($filters, $perPage, $this->actorId, $token),
                "movements" => app(CashMovementService::class)->listMovements($filters, $perPage, $this->actorId, $token),
                "miscExpenses" => MiscExpenseService::paginate($filters, $this->actorId, $perPage, $token),
            };

            $payload = $page->toArray();
            $body = json_encode($entity === "miscExpenses" ? $payload : ["bool" => true, "data" => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $elapsed = (hrtime(true) - $started) / 1000000;
            $retained = memory_get_usage(false) - $memory;
            $queries = $connection->getQueryLog();

        }finally {

            $connection->disableQueryLog();
            $connection->flushQueryLog();

            if($wasLogging) {

                $connection->enableQueryLog();

            }

        }

        $primary = null;

        $sqlBytes = 0;
        $date = self::ENTITIES[$entity]["date"];

        foreach($queries as $query) {

            self::check(!preg_match("/\\bcount\\s*\\(/i", $query["query"]), "COUNT found in a measured list request.");
            self::check(!preg_match("/\\boffset\\b/i", $query["query"]), "OFFSET found in a measured list request.");
            self::check((bool) preg_match("/^\\s*select\\b/i", $query["query"]), "A measured list issued a non-SELECT statement.");
            $sqlBytes += strlen($query["query"]) + strlen(json_encode($query["bindings"], JSON_THROW_ON_ERROR));

            if(preg_match("/\\bfrom\\s+`?".self::ENTITIES[$entity]["table"]."`?\\b/i", $query["query"]) && preg_match("/\\blimit\\s+([0-9]+)\\s*\\z/i", $query["query"], $limit)) {

                self::check((int) $limit[1] === min(100, max(1, $perPage)) + 1, "The primary list query did not fetch per_page + 1.");
                $primary ??= $query;

            }

        }

        self::check($primary !== null, "The primary limited list SELECT was not captured.");

        $bounds = [];

        foreach([$page->getCollection()->first(), $page->getCollection()->last()] as $item) {

            $bounds[] = $item === null ? null : ["id" => (string) $item->getRawOriginal("id"), "date" => (string) $item->getRawOriginal($date)];

        }

        return [
            "payload" => $payload, "bounds" => $bounds, "primary" => $primary,
            "metrics" => [
                "elapsed_ms" => round($elapsed, 3), "query_count" => count($queries), "sql_time_ms" => round(array_sum(array_column($queries, "time")), 3),
                "response_bytes" => strlen($body), "query_text_and_binding_bytes" => $sqlBytes,
                "retained_memory_delta_bytes" => $retained, "process_peak_bytes" => memory_get_peak_usage(false),
            ],
        ];

    }

    private function verify(array $result, array $oracle, int $perPage): void {

        $payload = $result["payload"];
        $ids = $this->ids($payload);
        self::check($ids === $oracle["ids"], "The service IDs differ from the independent SQL oracle.");
        self::check($payload["pagination_type"] === "cursor" && $payload["count"] === count($ids), "Invalid visible cursor count.");
        self::check($payload["per_page"] === min(100, max(1, $perPage)) && count($ids) <= 100, "Page size contract changed.");
        self::check($payload["has_next_page"] === $oracle["has_next"], "Incorrect next-page availability.");
        self::check(count($ids) === count(array_unique($ids)), "Duplicate IDs in a page.");

        foreach(["total", "last_page", "current_page", "from", "to"] as $key) {

            self::check(!array_key_exists($key, $payload), "Numbered pagination metadata leaked into cursor data.");

        }

        foreach(["next", "prev"] as $direction) {

            $url = $payload[$direction."_page_url"];
            $token = $payload[$direction."_cursor"];
            self::check(($url === null) === ($token === null), "Cursor URL and cursor presence differ.");

            if($url !== null) {

                parse_str((string) parse_url($url, PHP_URL_QUERY), $parameters);
                self::check(($parameters["cursor"] ?? null) === $token && (int) ($parameters["per_page"] ?? 0) === $payload["per_page"], "Cursor URL does not retain its sealed token and size.");
                self::check(!isset($parameters["page"]), "A cursor link contains a page offset.");

            }

        }

        $this->checkedRequests++;

        $this->checkedIds += count($ids);

    }

    /** Independent SQL, intentionally separate from all production query builders. */
    private function oracle(string $entity, array $filters, int $perPage, ?array $boundary = null, bool $previous = false): array {

        [$where, $bindings] = $this->oraclePredicates($entity, $filters);
        $table = self::ENTITIES[$entity]["table"];
        $date = self::ENTITIES[$entity]["date"];
        $index = $this->oracleIndex($entity, $filters);
        $indexIdentifier = "`".str_replace("`", "``", $index)."`";
        $direction = $previous ? "ASC" : "DESC";

        if($boundary !== null) {

            $operator = $previous ? ">" : "<";
            $where[] = "(t.{$date} {$operator} ? OR (t.{$date} = ? AND t.id {$operator} ?))";
            array_push($bindings, $boundary["date"], $boundary["date"], $boundary["id"]);

        }

        $rows = DB::select("SELECT t.id FROM {$table} t FORCE INDEX ({$indexIdentifier}) WHERE ".implode(" AND ", $where)." ORDER BY t.{$date} {$direction}, t.id {$direction} LIMIT ".($perPage + 1), $bindings);

        $hasMore = count($rows) > $perPage;
        $ids = array_map(static fn($row) => (string) $row->id, array_slice($rows, 0, $perPage));

        return ["ids" => $previous ? array_reverse($ids) : $ids, "has_next" => $previous ? $boundary !== null && count($ids) > 0 : $hasMore, "has_more_in_requested_direction" => $hasMore, "index_hint" => $index];

    }

    private function oracleIndex(string $entity, array $filters): string {

        return match($entity) {
            "sessions" => !empty($filters["cash_register_id"]) ? "cash_sessions_register_date_idx"
                : (!empty($filters["status"]) ? "cash_sessions_status_date_idx"
                    : (!empty($filters["branch_id"]) ? "cash_sessions_branch_date_idx" : "cash_sessions_date_idx")),
            "movements" => !empty($filters["cash_session_id"]) ? "cash_movements_session_date_idx"
                : (!empty($filters["branch_id"]) ? "cash_movements_branch_date_idx" : "cash_movements_status_date_idx"),
            "miscExpenses" => !empty($filters["branch_id"])
                ? (!empty($filters["status"]) ? "misc_expenses_branch_status_date_idx" : "misc_expenses_branch_date_idx")
                : (!empty($filters["status"]) ? "misc_expenses_status_date_idx" : "misc_expenses_date_idx"),
        };

    }

    private function oraclePredicates(string $entity, array $filters): array {

        $where = ["1 = 1"];
        $bindings = [];
        $date = self::ENTITIES[$entity]["date"];
        $add = static function(string $sql, ...$values) use (&$where, &$bindings): void {

            $where[] = $sql;
            array_push($bindings, ...$values);

        };

        foreach(["branch_id", "status"] as $column) {

            if(!empty($filters[$column])) {

                $add("t.{$column} = ?", $filters[$column]);

            }

        }

        if(!empty($filters["date_from"])) {

            $add("t.{$date} >= ?", $filters["date_from"].($entity === "miscExpenses" ? "" : " 00:00:00"));

        }

        if(!empty($filters["date_to"])) {

            $add("t.{$date} <= ?", $filters["date_to"].($entity === "miscExpenses" ? "" : " 23:59:59"));

        }

        if($entity === "sessions") {

            if(!empty($filters["cash_register_id"])) {

                $add("t.cash_register_id = ?", $filters["cash_register_id"]);

            }

            if(!empty($filters["search"])) {

                $like = "%".$filters["search"]."%";
                $add("(t.observation LIKE ? OR EXISTS (SELECT 1 FROM cash_registers cr WHERE cr.id = t.cash_register_id AND (cr.name LIKE ? OR cr.code LIKE ?)) OR EXISTS (SELECT 1 FROM users u WHERE (u.id = t.opened_by OR u.id = t.closed_by) AND u.name LIKE ?))", $like, $like, $like, $like);

            }

        }elseif($entity === "movements") {

            $add("t.status = ?", "active");

            foreach(["payment_method_id", "movement_type", "cash_session_id", "user_id"] as $column) {

                if(!empty($filters[$column])) {

                    $add("t.{$column} = ?", $filters[$column]);

                }

            }

            if(!empty($filters["cash_register_id"])) {

                $add("EXISTS (SELECT 1 FROM cash_sessions cs WHERE cs.id = t.cash_session_id AND cs.cash_register_id = ?)", $filters["cash_register_id"]);

            }

            if(!empty($filters["search"])) {

                $like = "%".$filters["search"]."%";
                $add("(t.reference LIKE ? OR t.note LIKE ? OR EXISTS (SELECT 1 FROM cash_sessions cs JOIN cash_registers cr ON cr.id = cs.cash_register_id WHERE cs.id = t.cash_session_id AND (cr.name LIKE ? OR cr.code LIKE ?)) OR EXISTS (SELECT 1 FROM users u WHERE u.id = t.user_id AND u.name LIKE ?))", $like, $like, $like, $like, $like);

            }

        }elseif(trim((string) ($filters["word"] ?? "")) !== "") {

            $like = "%".trim((string) $filters["word"])."%";
            $add("(t.concept LIKE ? OR t.reference LIKE ? OR t.description LIKE ? OR t.observation LIKE ?)", $like, $like, $like, $like);

        }

        return [$where, $bindings];

    }

    private function navigation(string $entity): array {

        $report = [];

        foreach([25, 100] as $perPage) {

            foreach(["first" => null, "deepTies" => max(1, (int) floor($this->rows / 2) + 7)] as $name => $pivotId) {

                $boundary = $pivotId === null ? null : $this->boundary($entity, $pivotId);
                $token = $boundary === null ? null : $this->token($entity, [], $perPage, $boundary);
                $first = $this->read($entity, [], $perPage, $token);
                $this->verify($first, $this->oracle($entity, [], $perPage, $boundary), $perPage);
                self::check($first["payload"]["next_cursor"] !== null, "Navigation fixture has no next page.");
                parse_str((string) parse_url($first["payload"]["next_page_url"], PHP_URL_QUERY), $link);
                $next = $this->read($entity, [], $perPage, $link["cursor"]);
                $this->verify($next, $this->oracle($entity, [], $perPage, $first["bounds"][1]), $perPage);
                self::check(!array_intersect($this->ids($first["payload"]), $this->ids($next["payload"])), "Adjacent pages repeat IDs.");
                $back = $this->read($entity, [], $perPage, $next["payload"]["prev_cursor"]);
                $this->verify($back, $this->oracle($entity, [], $perPage, $next["bounds"][0], true), $perPage);
                self::check($this->ids($first["payload"]) === $this->ids($back["payload"]), "Previous navigation did not restore the page.");
                $report[] = ["name" => $name, "per_page" => $perPage, "boundary_id" => $pivotId, "forward_and_backward_ids_match" => true, "adjacent_pages_disjoint" => true];

            }

        }

        $clamped = $this->read($entity, [], 1000, null);

        $this->verify($clamped, $this->oracle($entity, [], 100), 1000);

        return ["round_trips" => $report, "service_clamps_page_size_to_100" => true];

    }

    private function emptyPage(string $entity): array {

        $filters = ["date_from" => "9999-12-31", "date_to" => "9999-12-31"];
        $result = $this->read($entity, $filters, 25, null);
        $this->verify($result, $this->oracle($entity, $filters, 25), 25);
        self::check($result["payload"]["data"] === [] && !$result["payload"]["has_previous_page"] && !$result["payload"]["has_next_page"], "Empty list links are incorrect.");

        return ["rows" => 0, "links_are_null" => true, "metrics" => $result["metrics"]];

    }

    private function invalidCursors(): array {

        $report = [];

        foreach(array_keys(self::ENTITIES) as $entity) {

            $boundary = $this->boundary($entity, max(1, (int) floor($this->rows / 2)));
            $token = $this->token($entity, [], 25, $boundary);
            $cases = [
                "malformed" => ["not-a-valid-sealed-cursor", [], 25],
                "tampered" => [substr($token, 0, -1).($token[-1] === "A" ? "B" : "A"), [], 25],
                "filtersChanged" => [$token, ["branch_id" => (int) $this->manifest["second_branch_id"]], 25],
                "pageSizeChanged" => [$token, [], 100],
                "entityChanged" => [$this->token($entity === "sessions" ? "movements" : "sessions", [], 25, $this->boundary($entity === "sessions" ? "movements" : "sessions", 100)), [], 25],
            ];

            foreach($cases as $name => [$candidate, $filters, $perPage]) {

                $report[$entity][$name] = $this->rejects(fn() => $this->read($entity, $filters, $perPage, $candidate));

            }

        }

        $boundary = $this->boundary("sessions", 100);

        $token = $this->token("sessions", [], 25, $boundary);
        $report["context"]["actorChanged"] = $this->rejects(fn() => CashCursorPagination::paginate(CashSession::query(), "sessions", [], 25, $this->actorId + 1, $token));
        $context = app(TenantContext::class);
        $original = $context->get();

        try {

            $other = new TenantDatabase;
            $other->public_id = "cash-cursor-measure-other-tenant";
            $context->set($other);
            $report["context"]["tenantChanged"] = $this->rejects(fn() => CashCursorPagination::paginate(CashSession::query(), "sessions", [], 25, $this->actorId, $token));

        }finally {

            $context->set($original);

        }

        return $report;

    }

    private function rejects(callable $call): array {

        try {

            $call();

        }catch(ValidationException $exception) {

            self::check($exception->status === 422 && isset($exception->errors()["cursor"]), "Malformed cursor failed outside its 422 field contract.");

            return ["status" => 422, "field" => "cursor"];

        }

        throw new RuntimeException("An invalid cursor was accepted.");

    }

    private function exportCheck(): array {

        $firstDate = substr($this->boundary("movements", 1)["date"], 0, 10);
        $filters = [
            "cash_register_id" => (int) $this->manifest["register_id"], "search" => "CURSOR-0000000",
            "date_from" => $firstDate, "date_to" => $firstDate,
        ];

        $oracle = $this->oracle("movements", $filters, 100);
        self::check(!$oracle["has_next"], "Bounded export fixture unexpectedly exceeds 100 rows.");
        $token = $this->token("movements", $filters, 25, $this->boundary("movements", max(1, (int) floor($this->rows / 2))));
        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        $started = hrtime(true);

        try {

            // These UI navigation keys are intentionally irrelevant to the independent export query.
            $rows = app(CashMovementService::class)->movementsForExport($filters + ["cursor" => $token, "page" => 500000], $this->actorId)->all();

            $queries = $connection->getQueryLog();

        }finally {

            $connection->disableQueryLog();
            $connection->flushQueryLog();

        }

        $ids = array_map(static fn($row) => (string) $row->id, array_values($rows));
        self::check($ids === $oracle["ids"], "Export incorrectly inherited the UI cursor or page.");

        foreach($queries as $query) {

            self::check(!preg_match("/\\boffset\\b/i", $query["query"]), "OFFSET found in export.");

        }

        return [
            "bounded_rows" => count($ids), "ids_sha256" => hash("sha256", implode("\n", $ids)), "navigation_parameters_ignored" => true,
            "filters" => $filters,
            "elapsed_ms" => round((hrtime(true) - $started) / 1000000, 3), "query_count" => count($queries),
            "offset_queries" => 0, "bounded_export_guard_count_queries" => count(array_filter($queries, static fn($query) => preg_match("/\\bcount\\s*\\(/i", $query["query"]))),
            "scope" => "Small actual export bounded to the dataset's first date, separate from list timings; its bounded COUNT export-limit guard is allowed and is not a list COUNT.",
        ];

    }

    private function sweep(): array {

        $report = [];

        foreach(self::ENTITIES as $entity => $definition) {

            $table = $definition["table"];
            $date = $definition["date"];
            $lastId = null;
            $seen = 0;
            $sum = 0;
            $queries = 0;
            $previousId = $this->rows + 1;
            $previousDate = null;
            $hash = hash_init("sha256");
            $started = hrtime(true);

            do {

                $bindings = [];
                $where = "";

                if($lastId !== null) {

                    $where = " WHERE id < ?";
                    $bindings = [$lastId];

                }

                $batch = DB::select("SELECT id, {$date} AS boundary_date FROM {$table}{$where} ORDER BY id DESC LIMIT 5000", $bindings);

                $queries++;

                foreach($batch as $row) {

                    $id = (int) $row->id;
                    $seededDate = (string) $row->boundary_date;
                    self::check($id === $previousId - 1, "SQL sweep skipped, repeated or reordered a synthetic ID.");
                    self::check($previousDate === null || strcmp($seededDate, $previousDate) <= 0, "SQL primary-key sweep encountered an increasing seeded date.");
                    $seen++;
                    $sum += $id;
                    hash_update($hash, $id."\n");
                    $previousId = $id;
                    $previousDate = $seededDate;
                    $lastId = $id;

                }

                $batchCount = count($batch);
                unset($batch);

            }while($batchCount === 5000);

            self::check($seen === $this->rows && $sum === (int) ($this->rows * ($this->rows + 1) / 2) && $previousId === 1, "Full SQL sweep totals differ from the synthetic workload.");
            self::check($seen === (int) ($this->manifest["row_counts"][$table] ?? -1), "Manifest row count differs from the full sweep.");
            $report[$entity] = [
                "rows_visited" => $seen, "id_sum" => $sum, "expected_id_sum" => (int) ($this->rows * ($this->rows + 1) / 2),
                "id_sequence_sha256" => hash_final($hash), "all_ids_descending_contiguous" => true,
                "all_seeded_dates_nonincreasing" => true, "ordering" => "primaryKeyDesc; seeded date order verified",
                "queries" => $queries, "batch_size" => 5000, "elapsed_seconds" => round((hrtime(true) - $started) / 1000000000, 3),
                "api_calls" => 0, "count_queries" => 0, "offset_queries" => 0,
            ];
            fwrite(STDOUT, "Verified raw SQL sweep {$table}: {$seen} rows".PHP_EOL);

        }

        return $report;

    }

    private function plan(array $query): array {

        $result = ["sql" => $query["query"], "bindings" => $query["bindings"]];

        foreach(["explain" => "EXPLAIN ", "analyze" => "EXPLAIN ANALYZE "] as $name => $prefix) {

            try {

                $started = hrtime(true);
                $result[$name] = array_map(static fn($row) => (array) $row, DB::select($prefix.$query["query"], $query["bindings"]));
                $result[$name."_elapsed_ms"] = round((hrtime(true) - $started) / 1000000, 3);

            }catch(Throwable $exception) {

                $result[$name] = ["available" => false, "exception_class" => get_class($exception), "code" => (string) $exception->getCode()];

            }

        }

        return $result;

    }

    private function boundary(string $entity, int $pivotId): array {

        $definition = self::ENTITIES[$entity];
        $row = DB::table($definition["table"])->select(["id", $definition["date"]])->where("id", $pivotId)->first();
        self::check($row !== null, "Primary-key boundary is absent.");

        return ["date" => (string) $row->{$definition["date"]}, "id" => (string) $row->id];

    }

    private function token(string $entity, array $filters, int $perPage, array $boundary): string {

        return CashCursorPagination::encode(new Cursor([self::ENTITIES[$entity]["date"] => $boundary["date"], "id" => $boundary["id"]], true), $entity, $filters, $perPage, $this->actorId);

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

        if(!$condition) {

            throw new RuntimeException($message);

        }

    }

}
