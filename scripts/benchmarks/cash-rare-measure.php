<?php

declare(strict_types=1);

use App\Models\System\Organizations\{User};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Finance\{CashCursorPagination, CashMovementService, CashSessionService, MiscExpenseService};
use Illuminate\Database\{QueryException};
use Illuminate\Pagination\{Cursor, Paginator};
use Illuminate\Support\Facades\{DB};

/** Opt-in helper only. The owning runner selects and verifies its disposable tenant first. */
final class CashRareScaleMeasurement {

    private const ORACLE = "cash_rare_benchmark_oracle";
    private const HITS = "cash_rare_benchmark_hits";
    private const MARKER = "RARE-BENCH-98317";
    private const SNAPSHOT_BASELINE_V1 = "a52ef341269c8807c2d79049f7c9f14698eaa6013518be0a6b8bb50fe020d932";
    private const ENTITIES = [
        "sessions" => ["table" => "cash_sessions", "date" => "opened_at", "path" => "/cashRegisters/sessions/list", "word" => "search"],
        "movements" => ["table" => "cash_movements", "date" => "occurred_at", "path" => "/cashRegisters/movements/list", "word" => "search"],
        "miscExpenses" => ["table" => "misc_expenses", "date" => "expense_date", "path" => "/cashRegisters/miscExpenses/list", "word" => "word"],
    ];

    private int $actorId;
    private int $rows;
    private int $timeout;
    private int $verifiedRequests = 0;
    private int $verifiedRows = 0;
    private string $phase;
    private array $baseline = [];
    private array $profiles = [];
    private array $baselineSources = [];
    private bool $snapshotInstrumentationAcknowledged = false;

    public static function run(array $manifest): array {

        return (new self($manifest))->measure();

    }

    private function __construct(private readonly array $manifest) {

        $this->actorId = (int) ($manifest["actor_id"] ?? 0);
        $this->rows = (int) ($manifest["rows_per_table"] ?? 0);
        $this->phase = (string) ($manifest["rare_search_phase"] ?? "baseline");
        $this->timeout = (int) ($manifest["rare_search_query_timeout_ms"] ?? 30000);
        $this->snapshotInstrumentationAcknowledged = ($manifest["rare_search_acknowledge_snapshot_instrumentation"] ?? false) === true;
        $database = (string) ($manifest["database"] ?? "");
        $connection = DB::connection();
        self::check(PHP_INT_SIZE === 8 && app()->environment("testing"), "Rare-search measurement requires 64-bit testing PHP.");
        self::check(in_array($this->phase, ["baseline", "candidate"], true), "Choose rare_search_phase baseline or candidate.");
        self::check($this->timeout >= 1000 && $this->timeout <= 120000, "Query timeout must be between 1000 and 120000 ms.");
        self::check((bool) preg_match("/^blapos_testing_cash_cursor_[0-9]{14}_[a-f0-9]{8}$/D", $database), "Not an owned disposable cash benchmark database.");
        self::check($connection->getDriverName() === "mysql" && in_array($connection->getConfig("host"), ["127.0.0.1", "localhost", "::1"], true), "Rare-search measurement requires loopback MySQL.");
        self::check($connection->getDatabaseName() === $database && $connection->selectOne("SELECT DATABASE() AS db")->db === $database, "The active database differs from the ownership manifest.");
        $nonce = DB::table("cash_cursor_benchmark_guard")->value("nonce");
        self::check(is_string($nonce) && hash_equals($nonce, (string) ($manifest["nonce"] ?? "")), "Disposable database ownership mismatch.");
        self::check($this->actorId > 0 && $this->rows >= 1000, "Missing benchmark actor or sufficient seeded rows.");
        $references = CompanyReferenceDataService::forUser($this->actorId);
        self::check($references->allowedBranchIds() === null && $references->allowedCashRegisterIds() === null, "The owning benchmark actor must be unrestricted.");

        if($this->phase === "candidate") {

            $path = realpath((string) ($manifest["rare_search_baseline_report"] ?? ""));
            $directory = realpath(storage_path("app"));
            self::check($path !== false && $directory !== false && strcasecmp(dirname($path), $directory) === 0 && str_ends_with($path, ".json"), "Candidate requires the baseline JSON directly under storage/app.");
            $this->baseline = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            self::check(($this->baseline["measurement"] ?? null) === "rareSearch" && ($this->baseline["phase"] ?? null) === "baseline", "Not a rare-search baseline report.");
            self::check(($this->baseline["workload"]["database"] ?? null) === $database && ($this->baseline["workload"]["rows_per_table"] ?? null) === $this->rows && ($this->baseline["workload"]["actor_id"] ?? null) === $this->actorId, "The baseline belongs to a different fixture or actor.");
            self::check(($this->baseline["query_timeout_ms"] ?? null) === $this->timeout, "Both phases must use the same per-query deadline.");
            $baselineHelper = $this->baseline["helper_sha256"] ?? null;
            $sameHelper = $baselineHelper === hash_file("sha256", __FILE__);
            $declaredSnapshotUpgrade = $baselineHelper === self::SNAPSHOT_BASELINE_V1 && $this->snapshotInstrumentationAcknowledged;
            self::check($sameHelper || $declaredSnapshotUpgrade, "Changed instrumentation requires explicit rare_search_acknowledge_snapshot_instrumentation=true and the known V1 baseline hash.");

        }

        if($this->phase === "baseline") $this->loadBaseline();

    }

    private function measure(): array {

        $started = microtime(true);
        $sources = $this->sourceHashes();
        $fixtures = $this->phase === "baseline" ? $this->enrich() : $this->baseline["fixtures"];
        $this->profiles = $fixtures["profiles"];
        $this->verifyProfiles();
        $report = [
            "measured_at" => gmdate(DATE_ATOM), "measurement" => "rareSearch", "phase" => $this->phase,
            "php_version" => PHP_VERSION, "database_version" => DB::selectOne("SELECT VERSION() AS version")->version,
            "innodb_buffer_pool_bytes" => (int) DB::selectOne("SELECT @@innodb_buffer_pool_size AS bytes")->bytes,
            "query_timeout_ms" => $this->timeout, "helper_sha256" => hash_file("sha256", __FILE__),
            "helper_instrumentation_version" => "snapshot_control_v2",
            "baseline_helper_sha256" => $this->phase === "candidate" ? $this->baseline["helper_sha256"] : null,
            "snapshot_instrumentation" => [
                "acknowledged" => $this->snapshotInstrumentationAcknowledged,
                "change" => "V2 explicitly accepts at most one exact SET TRANSACTION ISOLATION LEVEL REPEATABLE READ per sessions request, without bindings. It is logged separately and remains in the existing request clock, SQL time, byte estimate and total query count. Entity SELECTs are captured as an ordered pipeline; the first bounded SELECT is not assumed to be the entire page query.",
                "pdo_transaction_boundary" => "PDO BEGIN/COMMIT do not appear in Laravel's query log, but remain inside the complete service hrtime interval. query_count counts logged statements, including the explicit SET; it is not a complete count of database protocol messages or round trips.",
                "unchanged" => "Original fixture/oracles, scenarios, sample counts, cursor and DTO comparisons, timeout policy, hrtime boundaries and JSON envelopes are unchanged. This is a declared instrumentation revision, not an identical helper hash across phases.",
            ],
            "product_sources_sha256" => $sources, "baseline_original_sources_sha256" => $this->phase === "baseline" ? $this->baselineSources : $this->baseline["baseline_original_sources_sha256"],
            "workload" => ["database" => $this->manifest["database"], "rows_per_table" => $this->rows, "row_counts" => $this->manifest["row_counts"] ?? [], "actor_id" => $this->actorId],
            "fixtures" => $fixtures,
            "methodology" => [
                "comparison" => "Same owned database, original inputs, IDs, dates, names, actors, resource sets, original-column collations, query deadline and scenario order. Baseline alone commits deterministic enrichments; candidate performs no fixture UPDATE. A complete independent input digest and every matching-set digest must equal baseline before timings are compared. Product DDL may still alter physical layout/cache state and must be reported separately; sequential phases are not randomized concurrency testing.",
                "oracle" => "Independent temporary projection of original fields and current catalog names, retaining separate columns and original collations. Autocommit copies at most 25000 rows per statement. Original parameterized OR LIKE and explicit allowed-resource sets determine matches, without product search builders, candidates, generated columns or hints. Complete matching sets are checked by count, ID sum and date/ID SHA-256 in bounded PHP blocks.",
                "timing" => "Actual scoped list services, eager relations, projection, opaque cursor links and complete original JSON envelopes; query logging is inside hrtime. Fixture preparation, oracle copies/digests, match scans, token creation and EXPLAIN are outside per-request timing. No HTTP, network, Vue or concurrent-load measurement.",
                "samples" => "Baseline uses three completed samples of first/25 only per case (60 planned samples); its nearest-rank p95 is the maximum of three and is not pooled with candidate samples. Candidate uses five samples at first/deep and25/100 (400 planned samples). A separate warm-up precedes each case/size. A SELECT deadline or explicit interruption marks the scenario not_completed and leaves both percentiles null, even if earlier samples completed. No timeout duration or partial run becomes a percentile.",
                "navigation" => "First and deep date/ID pages are sampled at capacities 25 and 100. Deep uses original ID floor(rows/2), not OFFSET or a percentile of filtered matches. Available next/previous links are verified against independent SQL; pages are not a complete service traversal of two million rows.",
                "scope" => "Real CompanyReferenceDataService resource resolution for an unrestricted actor, a non-admin restricted actor and an empty-scope actor. Independent predicates preserve NULL-branch/NULL-session global expenses. Module HTTP authorization remains a separate functional workload.",
                "limits" => "Warm local sequential service timings; no SLA, arbitrary data distribution, write-load or concurrency guarantee. Retained memory differs from cumulative PHP 8.1 process peak. SQL/binding byte estimates are not network traffic.",
            ],
            "fixture_fingerprint" => [], "cases" => [], "scenarios" => [], "semantic_checks" => [],
        ];

        try {

            foreach(self::ENTITIES as $entity => $definition) {

                $buildStarted = microtime(true);
                $fingerprint = $this->createOracle($entity);
                $report["fixture_fingerprint"][$entity] = $fingerprint;

                if($this->phase === "candidate") self::check($fingerprint === ($this->baseline["fixture_fingerprint"][$entity] ?? null), "Original fixture inputs or collations changed between phases for ".$entity);
                $report["oracle_build_seconds"][$entity] = round(microtime(true) - $buildStarted, 3);

                foreach($this->cases($entity, $fixtures) as $name => $case) {

                    $caseStarted = microtime(true);
                    $this->createHits($entity, $case);
                    $audit = $this->auditHits();
                    $caseKey = $entity."/".$name;

                    if($this->phase === "candidate") self::check($audit === ($this->baseline["cases"][$caseKey]["audit"] ?? null), "Original-LIKE matching set changed between phases for ".$caseKey);

                    if(isset($case["expected_ids"])) self::check($this->oraclePage(100, null)["ids"] === $case["expected_ids"], "Unexpected full-history fixture matches for ".$caseKey);

                    $report["cases"][$caseKey] = ["audit" => $audit, "filters" => $case["filters"], "profile" => $case["profile"], "preparation_seconds" => round(microtime(true) - $caseStarted, 3)];
                    fwrite(STDOUT, "Rare oracle {$caseKey}: ".$audit["matched_rows"]." complete matches; ".$report["cases"][$caseKey]["preparation_seconds"]." s".PHP_EOL);

                    $pageSizes = $this->phase === "baseline" ? [25] : [25, 100];

                    foreach($pageSizes as $perPage) {

                        $warmup = $this->attempt($entity, $case, $perPage, null);

                        $depths = $this->phase === "baseline" ? ["first" => null] : ["first" => null, "deep" => $this->boundary((int) floor($this->rows / 2))];

                        foreach($depths as $depth => $boundary) {

                            $report["scenarios"][] = $this->scenario($entity, $name, $case, $depth, $perPage, $boundary, $warmup["completed"], $this->phase === "baseline" ? 3 : 5);

                        }

                    }

                }

                $report["semantic_checks"][$entity] = $this->semanticChecks($entity, $fixtures);
                DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::HITS);
                DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::ORACLE);

            }

            $report["completed_scenarios"] = count(array_filter($report["scenarios"], static fn($scenario) => $scenario["status"] === "completed"));
            $report["not_completed_scenarios"] = count($report["scenarios"]) - $report["completed_scenarios"];
            $report["sampled_requests"] = array_sum(array_column($report["scenarios"], "sample_count"));
            $report["verified_requests"] = $this->verifiedRequests;
            $report["verified_row_occurrences"] = $this->verifiedRows;
            $report["list_invariants"] = ["count_queries" => 0, "offset_queries" => 0, "dml_queries" => 0, "ddl_queries" => 0, "maximum_per_page" => 100, "all_completed_sample_ids_match_original_oracle" => true,
                "transaction_controls_reported_separately" => true, "maximum_transaction_controls_per_sessions_request" => 1,
                "transaction_controls_for_other_entities" => 0,
            ];
            $report["product_sources_sha256_after"] = $this->sourceHashes();
            $report["product_sources_unchanged"] = $sources === $report["product_sources_sha256_after"];
            self::check($report["product_sources_unchanged"], "Product sources changed inside one measurement phase.");
            $report["elapsed_seconds"] = round(microtime(true) - $started, 3);
            $report["process_peak_bytes"] = memory_get_peak_usage(false);

            return $report;

        }finally {

            DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::HITS);
            DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::ORACLE);

        }

    }

    /** One-time preparation. Candidate loads this metadata and never rewrites these inputs. */
    private function enrich(): array {

        self::check(!DB::table("users")->where("email", "rare-reader-98317@example.test")->exists(), "Rare fixture already exists; use its baseline report for candidate, not another baseline.");
        $base = (int) floor($this->rows / 2) - 220;

        while($base % 17 === 0) $base++;
        $session = DB::table("cash_sessions")->find($base);
        self::check($session !== null, "Missing rare-search anchor session.");
        $method = DB::table("cash_movements")->where("cash_session_id", $base)->where("status", "active")->value("payment_method_id");
        self::check($method !== null, "Rare-search anchor must have an active payment method.");
        $fixtures = ["anchor_id" => $base, "branch_id" => (int) $session->branch_id, "register_id" => (int) $session->cash_register_id, "payment_method_id" => (int) $method];

        DB::transaction(function() use (&$fixtures, $base): void {

            $role = DB::table("roles")->insertGetId(["slug" => "rare-reader-98317", "name" => "Rare benchmark reader", "branch_scope_mode" => "all", "cash_register_scope_mode" => "all", "status" => "active"]);
            $template = (array) DB::table("users")->find($this->actorId);
            unset($template["id"]);

            foreach(["restricted", "empty"] as $name) {

                $reader = DB::table("users")->insertGetId(array_replace($template, ["role_id" => $role, "name" => "Rare original ".$name." 98317", "email" => "rare-".($name === "restricted" ? "reader" : "empty")."-98317@example.test", "document_number" => "RB98317".$name, "branch_scope_mode" => "restricted", "cash_register_scope_mode" => "restricted"]));
                $fixtures["profiles"][$name] = ["actor_id" => $reader, "branches" => $name === "restricted" ? [$fixtures["branch_id"]] : [], "registers" => $name === "restricted" ? [$fixtures["register_id"]] : []];

                if($name === "restricted") {

                    DB::table("user_branches")->insert(["user_id" => $reader, "branch_id" => $fixtures["branch_id"], "status" => "active"]);
                    DB::table("user_cash_registers")->insert(["user_id" => $reader, "cash_register_id" => $fixtures["register_id"], "status" => "active"]);

                }

            }
            $fixtures["profiles"]["all"] = ["actor_id" => $this->actorId, "branches" => null, "registers" => null];
            $fixtures["old_closer_name"] = "Rare original restricted 98317";
            $fixtures["closer_name"] = self::MARKER." CURRENT CLOSER";
            DB::table("users")->where("id", $fixtures["profiles"]["restricted"]["actor_id"])->update(["name" => $fixtures["closer_name"]]);
            $fixtures["old_register_name"] = (string) DB::table("cash_registers")->where("id", $fixtures["register_id"])->value("name");
            $fixtures["register_name"] = self::MARKER." CURRENT REGISTER";
            DB::table("cash_registers")->where("id", $fixtures["register_id"])->update(["name" => $fixtures["register_name"]]);
            $fixtures["sessions"] = [];
            $fixtures["movements"] = [];
            $fixtures["miscExpenses"] = [];
            $setSession = function(string $name, int $offset, array $changes) use (&$fixtures, $base): void {

                $id = $base + $offset;
                self::check(DB::table("cash_sessions")->where("id", $id)->exists(), "Missing session enrichment row.");
                DB::table("cash_sessions")->where("id", $id)->update($changes + ["status" => "closed"]);
                $fixtures["sessions"][$name] = $id;

            };
            $setSession("rare", 0, ["observation" => self::MARKER." S RARE"]);
            $setSession("unicode", 20, ["observation" => "CaféRareSession98317"]);
            $setSession("ascii_fold", 40, ["observation" => "CAFERareSession98317"]);

            foreach([511, 512, 513] as $index => $length) {

                $term = self::MARKER." S BOUNDARY";
                $setSession("boundary_".$length, 60 + 20 * $index, ["observation" => str_repeat("x", $length - strlen($term)).$term, "status" => $index === 2 ? "canceled" : "closed"]);

            }
            $setSession("long", 120, ["observation" => str_repeat("x", 60000).self::MARKER." S LATE"]);
            $setSession("null", 140, ["observation" => null, "closed_by" => null, "closed_at" => null, "status" => "open"]);
            $setSession("closer_a", 160, ["observation" => null, "closed_by" => $fixtures["profiles"]["restricted"]["actor_id"]]);
            $setSession("closer_b", 180, ["observation" => "No direct rare term", "closed_by" => $fixtures["profiles"]["restricted"]["actor_id"]]);
            $setSession("outside_scope", 1, ["observation" => self::MARKER." S RARE"]);
            $setExpense = function(string $name, int $offset, array $changes) use (&$fixtures, $base): void {

                $id = $base + $offset;
                self::check(DB::table("misc_expenses")->where("id", $id)->exists(), "Missing expense enrichment row.");
                DB::table("misc_expenses")->where("id", $id)->update($changes + ["status" => "active"]);
                $fixtures["miscExpenses"][$name] = $id;

            };
            $setExpense("rare", 0, ["reference" => self::MARKER." E RARE"]);
            $setExpense("unicode", 20, ["description" => "CaféRareExpense98317", "observation" => null]);
            $setExpense("ascii_fold", 40, ["description" => null, "observation" => "CAFERareExpense98317"]);

            foreach([127, 128, 129, 511, 512, 513] as $index => $length) {

                $term = self::MARKER." E BOUNDARY";
                $setExpense("boundary_".$length, 60 + 20 * $index, ["description" => str_repeat("x", $length - strlen($term)).$term, "observation" => null, "status" => $index === 2 ? "canceled" : "active"]);

            }
            $setExpense("long_description", 180, ["description" => str_repeat("x", 60000).self::MARKER." E LATE", "observation" => null]);
            $setExpense("long_observation", 200, ["description" => null, "observation" => str_repeat("x", 60000).self::MARKER." E LATE"]);
            $setExpense("concept_only", 220, ["concept" => self::MARKER." E CONCEPT", "reference" => null, "description" => null, "observation" => null]);
            $setExpense("global_null", 240, ["branch_id" => null, "cash_session_id" => null, "concept" => self::MARKER." E GLOBAL", "reference" => null, "description" => null, "observation" => null]);
            $setExpense("outside_scope", 1, ["reference" => self::MARKER." E RARE"]);
            $setExpense("split_fields", 260, ["reference" => "RARE-CROSS-LEFT", "concept" => "RARE-CROSS-RIGHT", "description" => null, "observation" => null]);
            $fixtures["movements"] = ["rare" => $base, "unicode" => $base + 20, "ascii_fold" => $base + 40];
            DB::table("cash_movements")->where("id", $base + 20)->update(["note" => "CaféRareMovement98317", "status" => "active"]);
            DB::table("cash_movements")->where("id", $base + 40)->update(["note" => "CAFERareMovement98317", "status" => "active"]);

        });
        $fixtures["write_scope"] = "Deterministic original rows and two non-admin readers are prepared once before baseline only. Dates/IDs/row counts stay fixed; catalog names are renamed before either measured phase. Candidate performs no fixture rewrite. Derived search columns/indexes are excluded from input fingerprints.";

        return $fixtures;

    }

    private function verifyProfiles(): void {

        foreach($this->profiles as $name => $profile) {

            $references = CompanyReferenceDataService::forUser((int) $profile["actor_id"]);
            self::check($references->allowedBranchIds() === $profile["branches"] && $references->allowedCashRegisterIds() === $profile["registers"], "Actual resource resolution differs from declared independent scope for ".$name);

        }

    }

    private function createOracle(string $entity): array {

        $connection = DB::connection();
        self::check($connection->transactionLevel() === 0 && !$connection->getPdo()->inTransaction() && (int) DB::selectOne("SELECT @@autocommit AS enabled")->enabled === 1, "Oracle copy requires autocommit without an active transaction.");
        $projection = match($entity) {
            "sessions" => "SELECT x.id,x.branch_id,x.cash_register_id,x.opened_by,x.closed_by,x.opened_at AS boundary_date,x.closed_at,x.opening_amount,x.expected_amount,x.counted_amount,x.difference_amount,x.status,x.observation,r.name AS register_name,r.code AS register_code,o.name AS opener_name,c.name AS closer_name FROM cash_sessions x LEFT JOIN cash_registers r ON r.id=x.cash_register_id LEFT JOIN users o ON o.id=x.opened_by LEFT JOIN users c ON c.id=x.closed_by",
            "movements" => "SELECT x.id,x.branch_id,x.cash_session_id,s.cash_register_id,x.payment_method_id,x.user_id,x.movement_type,x.amount,x.reference,x.note,x.occurred_at AS boundary_date,x.status,r.name AS register_name,r.code AS register_code,u.name AS user_name FROM cash_movements x LEFT JOIN cash_sessions s ON s.id=x.cash_session_id LEFT JOIN cash_registers r ON r.id=s.cash_register_id LEFT JOIN users u ON u.id=x.user_id",
            "miscExpenses" => "SELECT x.id,x.branch_id,x.cash_session_id,s.cash_register_id,x.expense_date AS boundary_date,x.status,x.concept,x.reference,x.description,x.observation,x.amount,x.payment_method_id,x.currency_id,x.misc_expense_category_id,x.responsible_user_id,r.name AS register_name,u.name AS responsible_name FROM misc_expenses x LEFT JOIN cash_sessions s ON s.id=x.cash_session_id LEFT JOIN cash_registers r ON r.id=s.cash_register_id LEFT JOIN users u ON u.id=x.responsible_user_id",
        };
        DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::ORACLE);
        DB::statement("CREATE TEMPORARY TABLE ".self::ORACLE." ENGINE=InnoDB AS ".$projection." WHERE 1=0");
        DB::statement("ALTER TABLE ".self::ORACLE." ADD PRIMARY KEY (id)");
        $copied = 0;

        for($start = 1; $start <= $this->rows; $start += 25000) {

            $end = min($this->rows + 1, $start + 25000);
            $copied += $connection->affectingStatement("INSERT INTO ".self::ORACLE." ".$projection." WHERE x.id >= ? AND x.id < ? ORDER BY x.id", [$start, $end]);

            if(($end - 1) % 250000 === 0 || $end - 1 === $this->rows) fwrite(STDOUT, "Rare projection {$entity}: {$copied}/{$this->rows}".PHP_EOL);

        }
        self::check($copied === $this->rows, "Independent oracle projection is incomplete.");
        $collations = [];

        foreach(DB::select("SHOW FULL COLUMNS FROM ".self::ORACLE) as $column) $collations[$column->Field] = $column->Collation;
        $digest = hash_init("sha256");
        $visited = 0;
        $last = 0;

        do {

            $block = DB::select("SELECT * FROM ".self::ORACLE." WHERE id > ? ORDER BY id LIMIT 5000", [$last]);

            foreach($block as $row) {

                hash_update($digest, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
                $visited++;
                $last = (int) $row->id;

            }

        }while(count($block) === 5000);
        self::check($visited === $this->rows, "Original input fingerprint did not visit every seeded row.");

        return ["rows" => $visited, "original_inputs_sha256" => hash_final($digest), "collations" => $collations];

    }

    private function cases(string $entity, array $fixtures): array {

        $word = self::ENTITIES[$entity]["word"];
        $ids = $fixtures[$entity];
        $case = static fn(string $term, string $profile = "all", array $filters = [], ?array $expected = null) => ["filters" => [$word => $term] + $filters, "profile" => $profile] + ($expected === null ? [] : ["expected_ids" => self::descendingIds($expected)]);

        if($entity === "movements") {

            return [
                "unicodeAccentUnbounded" => $case("CaféRareMovement98317", "all", [], [$ids["unicode"], $ids["ascii_fold"]]),
                "rareReferenceUnbounded" => $case("CURSOR-".str_pad((string) $ids["rare"], 10, "0", STR_PAD_LEFT), "all", [], [$ids["rare"]]),
                "absentUnbounded" => $case("RARE-ABSENT-MOVEMENT-98317", "all", [], []),
                "commonUnbounded" => $case("CURSOR-"),
            ];

        }
        $row = DB::table(self::ORACLE)->find($ids["rare"]);
        $day = substr((string) $row->boundary_date, 0, 10);
        $combined = ["branch_id" => $fixtures["branch_id"], "status" => $entity === "sessions" ? "closed" : "active", "date_from" => $day, "date_to" => $day];

        if($entity === "sessions") {

            $combined += ["cash_register_id" => $fixtures["register_id"], "user_id" => $this->actorId, "payment_method_id" => $fixtures["payment_method_id"]];

            return [
                "rareObservationUnbounded" => $case(self::MARKER." S RARE", "all", [], [$ids["rare"], $ids["outside_scope"]]),
                "absentUnbounded" => $case("RARE-ABSENT-SESSION-98317", "all", [], []),
                "unicodeAccentUnbounded" => $case("CaféRareSession98317", "all", [], [$ids["unicode"], $ids["ascii_fold"]]),
                "boundaryNotesUnbounded" => $case(self::MARKER." S BOUNDARY", "all", [], [$ids["boundary_511"], $ids["boundary_512"], $ids["boundary_513"]]),
                "lateLongNoteUnbounded" => $case(self::MARKER." S LATE", "all", [], [$ids["long"]]),
                "currentRegisterName" => $case($fixtures["register_name"]),
                "currentCloserName" => $case($fixtures["closer_name"], "all", [], [$ids["closer_a"], $ids["closer_b"]]),
                "restrictedCombinedFilters" => $case(self::MARKER." S", "restricted", $combined),
            ];

        }

        return [
            "rareReferenceUnbounded" => $case(self::MARKER." E RARE", "all", [], [$ids["rare"], $ids["outside_scope"]]),
            "absentUnbounded" => $case("RARE-ABSENT-EXPENSE-98317", "all", [], []),
            "unicodeAccentUnbounded" => $case("CaféRareExpense98317", "all", [], [$ids["unicode"], $ids["ascii_fold"]]),
            "boundaryNotesUnbounded" => $case(self::MARKER." E BOUNDARY", "all", [], array_map(static fn($length) => $ids["boundary_".$length], [127, 128, 129, 511, 512, 513])),
            "lateLongNoteUnbounded" => $case(self::MARKER." E LATE", "all", [], [$ids["long_description"], $ids["long_observation"]]),
            "conceptOnlyUnbounded" => $case(self::MARKER." E CONCEPT", "all", [], [$ids["concept_only"]]),
            "globalNullEmptyScope" => $case(self::MARKER." E GLOBAL", "empty", [], [$ids["global_null"]]),
            "restrictedCombinedFilters" => $case(self::MARKER." E", "restricted", $combined),
        ];

    }

    private function createHits(string $entity, array $case): void {

        $filters = $case["filters"];
        $profile = $this->profiles[$case["profile"]];
        $where = ["1=1"];
        $bindings = [];
        $add = static function(string $sql, mixed ...$values) use (&$where, &$bindings): void {

            $where[] = $sql;
            array_push($bindings, ...$values);

        };

        if($entity === "movements") $where[] = "status = 'active'";

        if($profile["registers"] !== null) {

            $in = $profile["registers"] ? "IN (".implode(",", array_fill(0, count($profile["registers"]), "?")).")" : "IN (NULL)";
            $add($entity === "miscExpenses" ? "(cash_session_id IS NULL OR cash_register_id ".$in.")" : "cash_register_id ".$in, ...$profile["registers"]);

        }

        if($entity === "miscExpenses" && $profile["branches"] !== null) {

            $add($profile["branches"] ? "(branch_id IS NULL OR branch_id IN (".implode(",", array_fill(0, count($profile["branches"]), "?"))."))" : "branch_id IS NULL", ...$profile["branches"]);

        }

        $simple = match($entity) {
            "sessions" => ["branch_id", "cash_register_id", "status"],
            "movements" => ["branch_id", "cash_register_id", "cash_session_id", "payment_method_id", "user_id", "movement_type"],
            "miscExpenses" => ["branch_id", "status"],
        };

        foreach($simple as $field) {

            if(!empty($filters[$field])) $add($field." = ?", $filters[$field]);

        }

        if($entity === "sessions" && !empty($filters["user_id"])) $add("(opened_by = ? OR closed_by = ?)", $filters["user_id"], $filters["user_id"]);

        if($entity === "sessions" && !empty($filters["payment_method_id"])) $add("(EXISTS (SELECT 1 FROM cash_session_payments p WHERE p.cash_session_id=o.id AND p.payment_method_id=?) OR EXISTS (SELECT 1 FROM cash_movements m WHERE m.cash_session_id=o.id AND m.payment_method_id=? AND m.status='active'))", $filters["payment_method_id"], $filters["payment_method_id"]);
        $word = $entity === "miscExpenses" ? trim((string) ($filters["word"] ?? "")) : (string) ($filters["search"] ?? "");

        $hasWord = $entity === "miscExpenses" ? $word !== "" : (bool) $word;

        if($hasWord) {

            $fields = match($entity) {
                "sessions" => ["observation", "register_name", "register_code", "opener_name", "closer_name"],
                "movements" => ["reference", "note", "register_name", "register_code", "user_name"],
                "miscExpenses" => ["concept", "reference", "description", "observation"],
            };
            $add("(".implode(" OR ", array_map(static fn($field) => $field." LIKE ?", $fields)).")", ...array_fill(0, count($fields), "%".$word."%"));

        }

        foreach(["date_from" => [">=", " 00:00:00"], "date_to" => ["<=", " 23:59:59"]] as $key => [$operator, $suffix]) {

            if(!empty($filters[$key])) $add("boundary_date ".$operator." ?", $filters[$key].($entity === "miscExpenses" ? "" : $suffix));

        }
        DB::statement("DROP TEMPORARY TABLE IF EXISTS ".self::HITS);
        DB::statement("CREATE TEMPORARY TABLE ".self::HITS." (id BIGINT UNSIGNED NOT NULL,boundary_date DATETIME NOT NULL,PRIMARY KEY (boundary_date,id),UNIQUE KEY hit_id (id)) ENGINE=InnoDB");
        DB::insert("INSERT INTO ".self::HITS." (id,boundary_date) SELECT id,boundary_date FROM ".self::ORACLE." o FORCE INDEX (PRIMARY) WHERE ".implode(" AND ", $where), $bindings);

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
                hash_update($digest, $row->id."|".$row->boundary_date."\n");

            }
            $boundary = $rows ? ["id" => (string) $rows[count($rows) - 1]->id, "date" => (string) $rows[count($rows) - 1]->boundary_date] : null;

        }while(count($rows) === 10000);
        self::check($count === (int) DB::table(self::HITS)->count(), "The complete independent match scan missed or duplicated rows.");

        return ["matched_rows" => $count, "id_sum" => (string) $sum, "date_id_sha256" => hash_final($digest)];

    }

    private function oraclePage(int $perPage, ?array $boundary, bool $previous = false, bool $extra = true): array {

        $where = "";
        $bindings = [];
        $direction = $previous ? "ASC" : "DESC";

        if($boundary !== null) {

            $operator = $previous ? ">" : "<";
            $where = " WHERE (boundary_date {$operator} ? OR (boundary_date = ? AND id {$operator} ?))";
            $bindings = [$boundary["date"], $boundary["date"], $boundary["id"]];

        }
        $rows = DB::select("SELECT id,boundary_date FROM ".self::HITS.$where." ORDER BY boundary_date {$direction},id {$direction} LIMIT ".($perPage + ($extra ? 1 : 0)), $bindings);
        $more = $extra && count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);

        if($previous) $rows = array_reverse($rows);

        return ["rows" => $rows, "ids" => array_map(static fn($row) => (string) $row->id, $rows), "has_next" => $previous ? $boundary !== null && count($rows) > 0 : $more, "has_previous" => $previous ? $more : $boundary !== null && count($rows) > 0];

    }

    private function scenario(string $entity, string $name, array $case, string $depth, int $perPage, ?array $boundary, bool $warmupCompleted, int $sampleCount): array {

        $actor = (int) $this->profiles[$case["profile"]]["actor_id"];
        $token = $boundary === null ? null : CashCursorPagination::encode(new Cursor([self::ENTITIES[$entity]["date"] => $this->cursorDate($entity, $boundary["date"]), "id" => $boundary["id"]], true), $entity, $case["filters"], $perPage, $actor);
        $oracle = $this->oraclePage($perPage, $boundary);
        $samples = [];
        $first = null;
        $interruption = null;

        for($sample = 0; $sample < $sampleCount; $sample++) {

            $attempt = $this->attempt($entity, $case, $perPage, $token);

            if(!$attempt["completed"]) {

                $interruption = $attempt["interruption"];
                break;

            }
            $result = $attempt["result"];
            $this->verify($result, $oracle, $perPage);
            $samples[] = $result["metrics"];
            $first ??= $result;

        }
        $complete = count($samples) === $sampleCount;
        $times = array_column($samples, "elapsed_ms");
        $navigation = [];

        if($complete && $first["payload"]["next_cursor"] !== null) {

            $attempt = $this->attempt($entity, $case, $perPage, $first["payload"]["next_cursor"]);
            $navigation["next_completed"] = $attempt["completed"];

            if($attempt["completed"]) {

                $next = $attempt["result"];
                $this->verify($next, $this->oraclePage($perPage, $first["bounds"][1]), $perPage);
                self::check(!array_intersect($oracle["ids"], $this->ids($next["payload"])), "Adjacent pages overlap.");

                if($next["payload"]["prev_cursor"] !== null) {

                    $back = $this->attempt($entity, $case, $perPage, $next["payload"]["prev_cursor"]);
                    $navigation["previous_completed"] = $back["completed"];

                    if($back["completed"]) {

                        $this->verify($back["result"], $this->oraclePage($perPage, $next["bounds"][0], true), $perPage);
                        self::check($this->ids($back["result"]["payload"]) === $oracle["ids"], "Next/previous did not restore the exact sampled page.");
                        $navigation["restored_page"] = true;

                    }

                }

            }

        }
        $record = [
            "entity" => $entity, "name" => $name, "depth" => $depth, "per_page" => $perPage, "filters" => $case["filters"], "profile" => $case["profile"],
            "boundary" => $boundary, "status" => $complete ? "completed" : "not_completed", "warmup_completed" => $warmupCompleted, "planned_samples" => $sampleCount, "sample_count" => count($samples), "samples" => $samples,
            "p50_ms" => $complete ? self::percentile($times, 0.5) : null, "p95_ms" => $complete ? self::percentile($times, 0.95) : null,
            "interruption" => $interruption, "returned_rows" => count($oracle["ids"]), "ids_sha256" => hash("sha256", implode("\n", $oracle["ids"])), "navigation" => $navigation,
        ];

        if($first !== null) {

            $record["primary_query"] = $first["primary"];
            $record["primary_query_role"] = $first["transaction_controls"] ? "First bounded SELECT; see query_pipeline for the complete entity SELECT sequence." : "First bounded entity SELECT.";
            $record["transaction_control_queries"] = $first["transaction_controls"];
            $record["query_pipeline"] = $first["query_pipeline"];

            if($depth === "first" && $perPage === 25) $record["primary_query"]["explain"] = array_map(static fn($row) => (array) $row, DB::select("EXPLAIN ".$first["primary"]["sql"], $first["primary"]["bindings"]));

        }
        fwrite(STDOUT, "Rare {$this->phase}/{$entity}/{$name}/{$depth}/{$perPage}: ".$record["status"]."; ".count($samples)."/{$sampleCount} samples; p95 ".($record["p95_ms"] ?? "null")." ms".PHP_EOL);

        return $record;

    }

    private function attempt(string $entity, array $case, int $perPage, ?string $token): array {

        try {

            return ["completed" => true, "result" => $this->read($entity, $case, $perPage, $token)];

        }catch(QueryException $exception) {

            $number = (int) ($exception->errorInfo[1] ?? 0);

            if(!in_array($number, [3024, 1317], true)) throw $exception;

            return ["completed" => false, "interruption" => ["mysql_errno" => $number, "query_timeout_ms" => $this->timeout, "percentiles_available" => false]];

        }

    }

    private function read(string $entity, array $case, int $perPage, ?string $token): array {

        $definition = self::ENTITIES[$entity];
        $actor = (int) $this->profiles[$case["profile"]]["actor_id"];
        Paginator::currentPathResolver(static fn() => "http://localhost".$definition["path"]);
        $connection = DB::connection();
        $oldTimeout = (int) DB::selectOne("SELECT @@SESSION.max_execution_time AS deadline")->deadline;
        DB::statement("SET SESSION max_execution_time = ".$this->timeout);
        $wasLogging = $connection->logging();
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        gc_collect_cycles();
        $memory = memory_get_usage(false);
        $started = hrtime(true);

        try {

            $sessionClass = $this->phase === "baseline" ? "App\\Services\\System\\Finance\\CashSessionBaselineService" : CashSessionService::class;
            $movementClass = $this->phase === "baseline" ? "App\\Services\\System\\Finance\\CashMovementBaselineService" : CashMovementService::class;
            $expenseClass = $this->phase === "baseline" ? "App\\Services\\System\\Finance\\MiscExpenseBaselineService" : MiscExpenseService::class;
            $page = match($entity) {
                "sessions" => app($sessionClass)->listSessions($case["filters"], $perPage, $actor, $token),
                "movements" => app($movementClass)->listMovements($case["filters"], $perPage, $actor, $token),
                "miscExpenses" => $expenseClass::paginate($case["filters"], $actor, $perPage, $token),
            };
            $payload = $page->toArray();
            $body = json_encode($entity === "miscExpenses" ? $payload : ["bool" => true, "data" => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $elapsed = (hrtime(true) - $started) / 1000000;
            $retained = memory_get_usage(false) - $memory;
            $queries = $connection->getQueryLog();

        }finally {

            $connection->disableQueryLog();
            $connection->flushQueryLog();
            DB::statement("SET SESSION max_execution_time = ".$oldTimeout);

            if($wasLogging) $connection->enableQueryLog();

        }
        $primary = null;
        $sqlBytes = 0;
        $transactionControls = [];
        $queryPipeline = [];

        foreach($queries as $query) {

            $isSnapshotControl = $query["query"] === "SET TRANSACTION ISOLATION LEVEL REPEATABLE READ" && $query["bindings"] === [];

            if($isSnapshotControl) {

                self::check($entity === "sessions" && $this->snapshotInstrumentationAcknowledged, "Snapshot transaction control requires the sessions entity and explicit instrumentation acknowledgement.");
                $transactionControls[] = ["sql" => $query["query"], "bindings" => $query["bindings"], "sql_time_ms" => $query["time"]];
                self::check(count($transactionControls) <= 1, "More than one snapshot transaction control was issued by a sessions request.");

            }else {

                self::check((bool) preg_match("/^\s*select\b/i", $query["query"]), "A measured list issued a statement outside SELECT or the exact declared sessions transaction control.");

                if(preg_match("/\bfrom\s+`?".$definition["table"]."`?\b/i", $query["query"])) $queryPipeline[] = ["sql" => $query["query"], "bindings" => $query["bindings"]];

            }
            self::check(!preg_match("/\bcount\s*\(|\boffset\b/i", $query["query"]), "COUNT/OFFSET found in a measured list.");
            $sqlBytes += strlen($query["query"]) + strlen(json_encode($query["bindings"], JSON_THROW_ON_ERROR));

            if($primary === null && preg_match("/\bfrom\s+`?".$definition["table"]."`?\b/i", $query["query"]) && preg_match("/\blimit\s+".($perPage + 1)."\s*$/i", $query["query"])) $primary = ["sql" => $query["query"], "bindings" => $query["bindings"]];

        }
        self::check($primary !== null, "The limited primary SELECT was not captured.");
        $bounds = [];

        foreach([$page->getCollection()->first(), $page->getCollection()->last()] as $item) {

            $bounds[] = $item === null ? null : ["id" => (string) $item->getRawOriginal("id"), "date" => $this->oracleDate($entity, (string) $item->getRawOriginal($definition["date"]))];

        }

        return ["payload" => $payload, "bounds" => $bounds, "primary" => $primary, "transaction_controls" => $transactionControls, "query_pipeline" => $queryPipeline, "metrics" => ["elapsed_ms" => round($elapsed, 3), "query_count" => count($queries), "select_query_count" => count($queries) - count($transactionControls), "transaction_control_query_count" => count($transactionControls), "sql_time_ms" => round(array_sum(array_column($queries, "time")), 3), "response_bytes" => strlen($body), "query_text_and_binding_bytes" => $sqlBytes, "retained_memory_delta_bytes" => $retained, "process_peak_bytes" => memory_get_peak_usage(false)]];

    }

    private function verify(array $result, array $oracle, int $perPage): void {

        $payload = $result["payload"];
        $ids = $this->ids($payload);
        self::check($ids === $oracle["ids"], "Scoped service IDs differ from the independent original-LIKE oracle.");
        self::check($payload["pagination_type"] === "cursor" && $payload["per_page"] === $perPage && $payload["count"] === count($ids), "Cursor size/count contract changed.");
        self::check($payload["has_next_page"] === $oracle["has_next"] && $payload["has_previous_page"] === $oracle["has_previous"], "Navigation availability differs from independent keysets.");
        self::check(count($ids) === count(array_unique($ids)), "A page contains duplicate IDs.");

        foreach(["total", "current_page", "last_page", "from", "to"] as $key) self::check(!array_key_exists($key, $payload), "Numbered pagination leaked into the cursor payload.");

        foreach($payload["data"] as $row) {

            foreach(array_keys($row) as $key) self::check(!str_starts_with((string) $key, "search_"), "Internal search projection leaked into a visible DTO.");

        }

        foreach(["next", "prev"] as $direction) {

            $url = $payload[$direction."_page_url"];
            $token = $payload[$direction."_cursor"];
            self::check(($url === null) === ($token === null), "Cursor URL/token presence differs.");

            if($url !== null) {

                parse_str((string) parse_url($url, PHP_URL_QUERY), $parameters);
                self::check(($parameters["cursor"] ?? null) === $token && (int) ($parameters["per_page"] ?? 0) === $perPage && !isset($parameters["page"]), "Cursor link lost its opaque token/size or added page.");

            }

        }
        $this->verifiedRequests++;
        $this->verifiedRows += count($ids);

    }

    private function semanticChecks(string $entity, array $fixtures): array {

        if($entity === "movements") return [];
        $word = self::ENTITIES[$entity]["word"];
        $checks = $entity === "sessions"
            ? ["oldCloserNameNoLongerMatches" => ["filters" => [$word => $fixtures["old_closer_name"]], "profile" => "all"], "emptyScopeStillEmpty" => ["filters" => [$word => self::MARKER." S"], "profile" => "empty"]]
            : ["fieldsAreNotConcatenated" => ["filters" => [$word => "RARE-CROSS-LEFTRARE-CROSS-RIGHT"], "profile" => "all"]];
        $results = [];

        foreach($checks as $name => $case) {

            $this->createHits($entity, $case);
            $audit = $this->auditHits();
            self::check($audit["matched_rows"] === 0, "Unexpected semantic fixture collision for ".$name);
            $attempt = $this->attempt($entity, $case, 25, null);

            if($attempt["completed"]) $this->verify($attempt["result"], $this->oraclePage(25, null), 25);
            $results[$name] = ["oracle" => $audit, "status" => $attempt["completed"] ? "completed" : "not_completed"];

        }

        return $results;

    }

    private function boundary(int $id): array {

        $row = DB::table(self::ORACLE)->find($id);
        self::check($row !== null, "Missing independent deep boundary.");

        return ["id" => (string) $row->id, "date" => (string) $row->boundary_date];

    }

    private function oracleDate(string $entity, string $date): string {

        return $entity === "miscExpenses" ? substr($date, 0, 10)." 00:00:00" : $date;

    }

    private function cursorDate(string $entity, string $date): string {

        return $entity === "miscExpenses" ? substr($date, 0, 10) : $date;

    }

    private function ids(array $payload): array {

        return array_map(static fn($row) => (string) $row["id"], $payload["data"]);

    }

    private static function descendingIds(array $ids): array {

        rsort($ids, SORT_NUMERIC);

        return array_map("strval", $ids);

    }

    private function sourceHashes(): array {

        $paths = [
            "app/Services/System/Finance/CashCursorPagination.php", "app/Services/System/Finance/CashCursorPaginator.php",
            "app/Services/System/Finance/CashSessionProjection.php", "app/Services/System/Finance/CashRegisterAccess.php",
            "app/Services/System/Base/CompanyReferenceDataService.php", "app/Services/System/Organizations/AccessScopeService.php",
            "app/Models/System/Finance/CashSession.php", "app/Models/System/Finance/MiscExpense.php", "app/Models/System/Finance/CashMovement.php",
        ];

        if($this->phase === "candidate") {

            array_push($paths, "app/Services/System/Finance/CashSessionService.php", "app/Services/System/Finance/MiscExpenseService.php", "app/Services/System/Finance/CashMovementService.php");
            array_push($paths, "database/migrations/2024_02_11_223124_create_init_companies_table.php", "database/migrations/2026_07_14_000001_create_expenses_industries_and_quotations_tables.php");
            array_push($paths, "app/Services/System/Finance/CashLikePattern.php", "app/Services/System/Finance/CashTextCandidates.php");

            foreach(glob(base_path("app/Services/System/Finance/*Search*.php")) ?: [] as $path) $paths[] = str_replace("\\", "/", substr($path, strlen(base_path()) + 1));

        }else {

            array_push($paths, "storage/app/cash-rare-baseline/companies.migration.php", "storage/app/cash-rare-baseline/expenses.migration.php");

            foreach(["CashSessionService", "MiscExpenseService", "CashMovementService", "CashMovementSearch"] as $class) {

                $paths[] = "storage/app/cash-rare-baseline/".$class.".source.php";
                $paths[] = "storage/app/cash-rare-baseline/".$class.".baseline.php";

            }

        }
        $paths = array_unique($paths);
        sort($paths);
        $hashes = [];

        foreach($paths as $path) {

            $hash = hash_file("sha256", base_path($path));
            self::check(is_string($hash), "Could not fingerprint source ".$path);
            $hashes[$path] = $hash;

        }

        return $hashes;

    }

    private function loadBaseline(): void {

        $directory = realpath(storage_path("app/cash-rare-baseline"));
        self::check($directory !== false && strcasecmp(dirname($directory), realpath(storage_path("app"))) === 0, "The baseline source directory must be directly inside workspace storage/app.");
        $record = json_decode(file_get_contents($directory."/original-source-hashes.json"), true, flags: JSON_THROW_ON_ERROR);
        $replacements = ["CashMovementSearch" => "CashMovementBaselineSearch", "CashMovementService" => "CashMovementBaselineService", "CashSessionService" => "CashSessionBaselineService", "MiscExpenseService" => "MiscExpenseBaselineService"];

        foreach($replacements as $class => $renamed) {

            $source = $directory."/".$class.".source.php";
            $baseline = $directory."/".$class.".baseline.php";
            self::check(hash_file("sha256", $source) === ($record[$class] ?? null), "The original baseline source differs from its captured hash for ".$class);
            $expected = str_replace(array_keys($replacements), array_values($replacements), file_get_contents($source));
            self::check(hash("sha256", $expected) === hash_file("sha256", $baseline), "The executable baseline differs by more than class renaming for ".$class);
            $this->baselineSources[$class] = $record[$class];

        }

        foreach(array_keys($replacements) as $class) require_once $directory."/".$class.".baseline.php";

    }

    private static function percentile(array $values, float $percentile): float {

        sort($values, SORT_NUMERIC);

        return $values[max(0, (int) ceil(count($values) * $percentile) - 1)];

    }

    private static function check(bool $condition, string $message): void {

        if(!$condition) throw new RuntimeException($message);

    }

}
