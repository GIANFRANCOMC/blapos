<?php

declare(strict_types=1);

/** Opt-in semantic regression only: writes fixtures inside a rolled-back blapos_testing transaction. */
use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, ShareTenantAnnouncements, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Finance\{CashMovementService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use Illuminate\Support\Facades\{DB};

$options = getopt("", ["run", "report:"]);

if(!isset($options["run"])) {

    fwrite(STDERR, "Opt in with --run. Requires the existing local blapos_testing schema; all fixture writes are rolled back.\n");
    exit(1);

}

$root = dirname(__DIR__, 2);

if(is_file($root."/bootstrap/cache/config.php")) {

    fwrite(STDERR, "Do not use cached Laravel configuration for this regression. No database was connected.\n");
    exit(1);

}

$reportPath = (string) ($options["report"] ?? $root."/storage/logs/cash-movement-search-equivalence.json");
$reportDirectory = realpath(dirname($reportPath));
$allowedDirectory = realpath($root."/storage/logs");

if($reportDirectory === false || $allowedDirectory === false || strcasecmp($reportDirectory, $allowedDirectory) !== 0 || !str_ends_with($reportPath, ".json")) {

    fwrite(STDERR, "The report must be a JSON file directly under storage/logs. No database was connected.\n");
    exit(1);

}

foreach(["APP_ENV" => "testing", "DB_CONNECTION" => "mysql", "DB_DATABASE" => "blapos_testing", "CACHE_DRIVER" => "array", "SESSION_DRIVER" => "array", "QUEUE_CONNECTION" => "sync", "MAIL_MAILER" => "array"] as $key => $value) {

    putenv($key."=".$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;

}

require $root."/vendor/autoload.php";

final class CashSearchHttpHarness extends Tests\TestCase {

    use Tests\Concerns\ProvisionsSystemDatabase;

    public function boot(): void {
        parent::setUp();
    }
    public function provision(): void {
        $this->provisionSystemDatabase();
    }
    public function stop(): void {
        parent::tearDown();
    }
    public function smoke(): void {
    }

}

final class CashSearchEquivalence {

    private int $checks = 0;
    private int $serviceCalls = 0;
    private int $httpCalls = 0;
    private array $queries = [];
    private array $labels = [];
    private array $rows = [];
    private array $cases = [];
    private array $registers = [];
    private array $branches = [];
    private array $writers = [];
    private int $generatedColumnsChecked = 0;
    private int $payment;
    private int $otherPayment;
    private User $admin;
    private User $reader;
    private User $denied;

    public function __construct(private readonly CashSearchHttpHarness $http) {
    }

    private function same(mixed $expected, mixed $actual, string $label): void {

        $this->checks++;

        if($expected !== $actual) {

            throw new RuntimeException($label." expected=".json_encode($expected, JSON_UNESCAPED_UNICODE)." actual=".json_encode($actual, JSON_UNESCAPED_UNICODE));

        }

    }

    /** This is the old search predicate, independent of the product builder and any new search index. */
    private function oracle(array $filters, ?array $allowed = null, ?array $boundary = null): array {

        $where = ["m.status = 'active'"];
        $bindings = [];

        foreach(["branch_id", "cash_session_id", "payment_method_id", "user_id", "movement_type"] as $column) {

            if(!empty($filters[$column])) {

                $where[] = "m.{$column} = ?";
                $bindings[] = $filters[$column];

            }

        }

        if(!empty($filters["cash_register_id"]) || $allowed !== null) {

            $sessionWhere = ["s.id = m.cash_session_id"];

            if(!empty($filters["cash_register_id"])) {

                $sessionWhere[] = "s.cash_register_id = ?";
                $bindings[] = $filters["cash_register_id"];

            }

            if($allowed !== null) {

                $sessionWhere[] = empty($allowed) ? "0 = 1" : "s.cash_register_id IN (".implode(",", array_fill(0, count($allowed), "?")).")";
                array_push($bindings, ...$allowed);

            }

            $where[] = "EXISTS (SELECT 1 FROM cash_sessions s WHERE ".implode(" AND ", $sessionWhere).")";

        }

        // Preserve PHP when($search) compatibility, including the inactive string "0" case.
        if($search = $filters["search"] ?? null) {

            $pattern = "%{$search}%";
            $where[] = "(m.reference LIKE ? OR m.note LIKE ? OR m.cash_session_id IN (SELECT s2.id FROM cash_sessions s2 WHERE s2.cash_register_id IN (SELECT r.id FROM cash_registers r WHERE r.name LIKE ? OR r.code LIKE ?)) OR m.user_id IN (SELECT u.id FROM users u WHERE u.name LIKE ?))";
            array_push($bindings, $pattern, $pattern, $pattern, $pattern, $pattern);

        }

        if(!empty($filters["date_from"])) {

            $where[] = "m.occurred_at >= ?";
            $bindings[] = $filters["date_from"]." 00:00:00";

        }

        if(!empty($filters["date_to"])) {

            $where[] = "m.occurred_at <= ?";
            $bindings[] = $filters["date_to"]." 23:59:59";

        }

        if($boundary !== null) {

            $where[] = "(m.occurred_at < ? OR (m.occurred_at = ? AND m.id < ?))";
            array_push($bindings, $boundary["occurred_at"], $boundary["occurred_at"], $boundary["id"]);

        }

        return array_map(static fn($row): int => (int) $row->id, DB::select("SELECT m.id FROM cash_movements m WHERE ".implode(" AND ", $where)." ORDER BY m.occurred_at DESC, m.id DESC", $bindings));

    }

    private function page(array $filters, User $actor, int $size, ?string $token): array {

        $this->queries = [];
        $page = app(CashMovementService::class)->listMovements($filters, $size, (int) $actor->id, $token)->toArray();
        $this->serviceCalls++;
        $this->same("cursor", $page["pagination_type"], "cursor contract");

        foreach($page["data"] as $row) {

            $this->same(false, array_key_exists("search_note_prefix", $row), "generated prefix stays outside DTO");
            $this->same(false, array_key_exists("search_note_is_long", $row), "generated length flag stays outside DTO");
            $this->same([], array_values(array_filter(array_keys($row), static fn($key) => str_starts_with($key, "search_"))), "search acceleration fields stay outside DTO");

        }

        foreach($this->queries as $sql) {

            if(str_contains($sql, "cash_movements")) {

                $this->same(0, preg_match("/\\bcount\\s*\\(|\\boffset\\b/i", $sql), "list has no COUNT/OFFSET");

            }

        }

        return $page;

    }

    private function compare(string $name, array $filters, User $actor, ?array $allowed = null, int $size = 100): array {

        $expected = $this->oracle($filters, $allowed);
        $page = $this->page($filters, $actor, $size, null);
        $first = $page;
        $pages = [$page];
        $actual = array_column($page["data"], "id");

        while($page["next_cursor"] !== null) {

            $page = $this->page($filters, $actor, $size, $page["next_cursor"]);
            array_push($actual, ...array_column($page["data"], "id"));
            $pages[] = $page;
            $this->same(true, count($pages) < 100, "finite fixture navigation");

        }

        $actual = array_map("intval", $actual);
        $this->same($expected, $actual, $name." complete ordered IDs");

        for($index = count($pages) - 2; $index >= 0; $index--) {

            $page = $this->page($filters, $actor, $size, $page["prev_cursor"]);
            $this->same(array_column($pages[$index]["data"], "id"), array_column($page["data"], "id"), $name." previous page ".$index);

        }

        $this->same(null, $page["prev_cursor"], $name." first boundary");
        $exported = app(CashMovementService::class)->movementsForExport($filters, (int) $actor->id)->map(static fn($row): int => (int) $row->id)->all();
        $this->same($expected, $exported, $name." export IDs");
        $this->cases[$name] = ["search" => $filters["search"] ?? null, "expected_labels" => array_map(fn($id) => $this->labels[$id] ?? "foreign:".$id, $expected), "matched" => count($actual), "page_size" => $size];

        return $first;

    }

    private function http(string $route, array $filters, int $status = 200, ?string $cursor = null) {

        $response = $this->http->getJson(route($route, [], false)."?".http_build_query(["filter" => $filters, "per_page" => 3, "cursor" => $cursor]));
        $this->httpCalls++;
        $this->same($status, $response->getStatusCode(), "HTTP ".$route);

        return $response;

    }

    private function restrict(?array $registers, ?array $branches = null): void {

        DB::table("users")->where("id", $this->reader->id)->update(["cash_register_scope_mode" => $registers === null ? "inherit" : "restricted", "branch_scope_mode" => $branches === null ? "inherit" : "restricted"]);
        DB::table("user_cash_registers")->where("user_id", $this->reader->id)->delete();
        DB::table("user_branches")->where("user_id", $this->reader->id)->delete();

        foreach($registers ?? [] as $id) DB::table("user_cash_registers")->insert(["user_id" => $this->reader->id, "cash_register_id" => $id, "status" => "active"]);
        foreach($branches ?? [] as $id) DB::table("user_branches")->insert(["user_id" => $this->reader->id, "branch_id" => $id, "status" => "active"]);

        AccessScopeService::clearUserCache((int) $this->reader->id);
        $this->reader->refresh();

    }

    private function fixture(): void {

        $this->http->provision();
        $this->admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $marker = "TEXT_EQ_".bin2hex(random_bytes(4));
        DB::table("companies_sub_sections")->update(["status" => "active"]);
        CompanySectionService::clearTenantCache();
        RolePermissionService::clearRoleCache((int) $this->admin->role_id);
        $branch = (array) DB::table("branches")->first();
        unset($branch["id"]);

        foreach(["A", "B"] as $suffix) {

            $this->branches[] = DB::table("branches")->insertGetId(array_replace($branch, ["internal_code" => $marker.$suffix, "name" => $marker.$suffix]));

        }

        foreach([["Caja Ñandú São Paulo", "CÓD_100%\\F"], ["Caja neutral", null]] as $index => [$name, $code]) {

            $this->registers[] = DB::table("cash_registers")->insertGetId(["branch_id" => $this->branches[$index], "name" => $name, "code" => $code, "is_main" => false, "status" => "active", "created_by" => $this->admin->id]);

        }

        $payment = (array) DB::table("payment_methods")->first();
        $this->otherPayment = (int) $payment["id"];
        unset($payment["id"]);
        $this->payment = DB::table("payment_methods")->insertGetId(array_replace($payment, ["code" => $marker, "name" => $marker]));
        $readerRole = DB::table("roles")->insertGetId(["slug" => $marker."reader", "name" => "Search reader", "status" => "active"]);
        $deniedRole = DB::table("roles")->insertGetId(["slug" => $marker."denied", "name" => "Search denied", "status" => "active"]);
        $module = (int) DB::table("sub_sections")->where("dom_route", "cash_movements.index")->value("id");
        DB::table("role_sub_sections")->insert(["role_id" => $readerRole, "sub_section_id" => $module, "actions" => json_encode(["view", "export"]), "status" => "active"]);
        $user = $this->admin->getRawOriginal();
        unset($user["id"]);

        foreach(["José Muñoz ÁLVARO", "Neutral Writer", "", "Renombrable antiguo"] as $index => $name) {

            $this->writers[] = DB::table("users")->insertGetId(array_replace($user, ["name" => $name, "email" => $marker.$index."@example.test", "document_number" => $marker.$index]));

        }

        $this->reader = User::findOrFail(DB::table("users")->insertGetId(array_replace($user, ["name" => "Search reader", "email" => $marker."reader@example.test", "document_number" => $marker."r", "role_id" => $readerRole])));
        $this->denied = User::findOrFail(DB::table("users")->insertGetId(array_replace($user, ["name" => "Search denied", "email" => $marker."denied@example.test", "document_number" => $marker."d", "role_id" => $deniedRole])));
        $sessions = [];

        foreach(["open", "closed", "canceled"] as $status) {

            foreach($this->registers as $index => $register) {

                $sessions[$status][$index] = DB::table("cash_sessions")->insertGetId(["branch_id" => $this->branches[$index], "cash_register_id" => $register, "opened_by" => $this->admin->id, "closed_by" => $status === "open" ? null : $this->admin->id, "opened_at" => "2025-08-01 08:00:00", "closed_at" => $status === "open" ? null : "2025-08-01 18:00:00", "status" => $status, "created_by" => $this->admin->id]);

            }

        }

        $specs = [
            ["reference_accent", "Abono CAFÉ Niño Straße Ångström ΩMEGA", null, 1, 1, "closed"],
            ["note_accent", null, "Canción café NINO decomposed Cafe\u{0301} 😀 漢字", 1, 1, "closed"],
            ["name_register", null, null, 0, 1, "open"],
            ["name_user", null, null, 1, 0, "canceled"],
            ["duplicate_sources", "café JOSE Ñandú", "café JOSE Ñandú", 0, 0, "closed"],
            ["deep_note", "Documento profundo", str_repeat("x", 60000)." DEEP_NEEDLE_CAFÉ al final", 1, 1, "closed"],
            ["long_prefix", "Documento largo", "LONG_PREFIX_MATCH ".str_repeat("y", 50000), 1, 1, "closed"],
            ["ascii_511", "Boundary note", str_repeat("a", 504)."Z511END", 1, 1, "closed"],
            ["ascii_512", "Boundary note", str_repeat("b", 505)."Z512END", 1, 1, "closed"],
            ["ascii_513", "Boundary note", str_repeat("c", 506)."Z513END", 1, 1, "closed"],
            ["unicode_511", "Boundary note", str_repeat("é", 504)."U511END", 1, 1, "closed"],
            ["unicode_512", "Boundary note", str_repeat("😀", 505)."U512END", 1, 1, "closed"],
            ["unicode_513", "Boundary note", str_repeat("漢", 506)."U513END", 1, 1, "closed"],
            ["combining_511", "Boundary note", str_repeat("e\u{0301}", 252)."C511END", 1, 1, "closed"],
            ["prefix_seam", "Boundary note", str_repeat("s", 508)."SEAM_TOKEN", 1, 1, "closed"],
            ["spaces_512", "Boundary note", str_repeat("w", 500)."TAIL        ", 1, 1, "closed"],
            ["spaces_513", "Boundary note", str_repeat("w", 500)."TAIL         ", 1, 1, "closed"],
            ["separate_fields", "CROSS_FIELD_LEFT", "CROSS_FIELD_RIGHT", 1, 1, "closed"],
            ["joined_text_in_one_field", "CROSS_FIELD_LEFTCROSS_FIELD_RIGHT", null, 1, 1, "closed"],
            ["nul_reference", "A\0B", null, 1, 1, "closed"],
            ["control_note", "Control fixture", implode(" ", array_map(static fn($code) => "A".chr($code)."B", array_merge(range(0, 31), [127]))), 1, 1, "closed"],
            ["ascii_reference_unicode_note", "ASCII_REFERENCE_MATCH", "café Unicode", 1, 1, "closed"],
            ["unicode_reference_ascii_note", "Referencia café", "ASCII_NOTE_MATCH", 1, 1, "closed"],
            ["null_reference_ascii_note", null, "ASCII_NOTE_ONLY", 1, 1, "closed"],
            ["unicode_kelvin", "Kelvin sign", "İstanbul ıstanbul", 1, 1, "closed"],
            ["literal_percent", "100% descuento", null, 1, 1, "closed"],
            ["wildcard_percent", "100XYZ descuento", null, 1, 1, "closed"],
            ["literal_underscore", "under_score", null, 1, 1, "closed"],
            ["wildcard_underscore", "underXscore", null, 1, 1, "closed"],
            ["literal_slash", "path\\folder", null, 1, 1, "closed"],
            ["escaped_letter", "pathfolder", null, 1, 1, "closed"],
            ["trailing_escape_percent", "abc%", null, 1, 1, "closed"],
            ["trailing_escape_other", "abcX", null, 1, 1, "closed"],
            ["punctuation", "a.b+c?[] quote' value", null, 1, 1, "closed"],
            ["like_ss", "strasse", null, 1, 1, "closed"],
            ["like_sz", "straße", null, 1, 1, "closed"],
            ["empty_sources_null_session", null, null, null, 2, "closed"],
            ["null_session_reference", "Abono CAFÉ sin sesión", null, null, 1, "closed"],
            ["null_session_user", null, null, null, 0, "closed"],
            ["rename_user", null, null, 1, 3, "closed"],
            ["empty_reference", "", "", null, 2, "closed"],
        ];

        // Interleave every source/date, so a source-specific top-k candidate bug is visible across pages.
        foreach(array_merge($specs, $specs) as $index => [$label, $reference, $note, $side, $writer, $sessionStatus]) {

            $date = "2025-08-".str_pad((string) (2 + intdiv($index, 6)), 2, "0", STR_PAD_LEFT)." 12:00:00";
            $id = DB::table("cash_movements")->insertGetId(["branch_id" => $this->branches[$side ?? 0], "cash_session_id" => $side === null ? null : $sessions[$sessionStatus][$side], "payment_method_id" => $this->payment, "user_id" => $this->writers[$writer], "movement_type" => $index % 3 === 0 ? "expense" : "income", "origin_type" => "search_equivalence", "amount" => $index % 3 === 0 ? "-2.125" : "2.125", "reference" => $reference, "note" => $note, "occurred_at" => $date, "status" => "active", "created_by" => $this->admin->id]);
            $this->labels[$id] = $label."_".$index;
            $this->rows[$id] = ["id" => $id, "occurred_at" => $date, "cash_session_id" => $side === null ? null : $sessions[$sessionStatus][$side]];

        }

        $sample = (array) DB::table("cash_movements")->where("id", array_key_first($this->labels))->first();
        unset($sample["id"]);
        $sample = array_filter($sample, static fn($key) => !str_starts_with($key, "search_"), ARRAY_FILTER_USE_KEY);

        foreach(["canceled", "inactive"] as $status) {

            $id = DB::table("cash_movements")->insertGetId(array_replace($sample, ["status" => $status]));
            $this->labels[$id] = "excluded_".$status;

        }

    }

    public function run(): array {

        $this->fixture();
        DB::listen(function($event): void { $this->queries[] = $event->sql; });
        $base = ["payment_method_id" => $this->payment];
        $terms = ["cafe", "CAFÉ", "Cafe\u{0301}", "nino", "NIÑO", "ñ", "jose", "MUÑOZ", "nandú", "SAO", "CÓD", "100%", "100\\%", "under_score", "under\\_score", "path\\folder", "path\\\\folder", "abc\\", "%", "_", "\\", "a.b+c?[]", "quote'", "ss", "ß", "😀", "漢字", "DEEP_NEEDLE", "DEEP_NEEDLE_CAFE", "LONG_PREFIX_MATCH", "Z511END", "Z512END", "Z513END", "U511END", "U512END", "U513END", "C511END", "SEAM_TOKEN", "TAIL ", "TAIL        ", "CROSS_FIELD_LEFTCROSS_FIELD_RIGHT", "AB", "A_B", "A%B", "ASCII_REFERENCE_MATCH", "ascii_note_match", "ASCII_NOTE_ONLY", "kelvin", "istanbul", "no_coincidencia_única", "", "0", " ", "ＡＳＣＩＩ", "ｃａｆｅ", "KELVIN", "İSTANBUL", "Æ", "æ", "ﬁ", "ﬃ", "CAFÉ%", "CAFÉ_", "CAFÉ\\%", "A\u{0301}B", "A\0B", "A\x1fB", "A\x7fB", "１００％", "ｕｎｄｅｒ＿ｓｃｏｒｅ"];

        foreach($terms as $index => $term) {

            $this->compare("admin_term_".$index, $base + ["search" => $term], $this->admin, null, in_array($term, ["cafe", "%", "_", "jose", "nandú", "DEEP_NEEDLE"], true) ? 3 : 100);

        }

        foreach([
            "register" => ["cash_register_id" => $this->registers[0]],
            "branch" => ["branch_id" => $this->branches[0]],
            "user" => ["user_id" => $this->writers[0]],
            "session" => ["cash_session_id" => $this->rows[array_key_first($this->rows)]["cash_session_id"]],
            "movement_type" => ["movement_type" => "expense"],
            "date" => ["date_from" => "2025-08-03", "date_to" => "2025-08-05"],
            "combined" => ["cash_register_id" => $this->registers[1], "branch_id" => $this->branches[1], "movement_type" => "income", "date_from" => "2025-08-03"],
        ] as $name => $extra) {

            $this->compare("filter_".$name, $base + ["search" => "cafe"] + $extra, $this->admin, null, 3);

        }

        $this->restrict([$this->registers[0]]);
        $this->compare("reader_scope", $base + ["search" => "%"], $this->reader, [$this->registers[0]], 3);
        $this->compare("reader_denied_register", $base + ["search" => "%", "cash_register_id" => $this->registers[1]], $this->reader, [$this->registers[0]]);
        $this->restrict([]);
        $this->compare("reader_empty_scope", $base + ["search" => "%"], $this->reader, []);
        $this->restrict(null, [$this->branches[1]]);
        $this->compare("reader_branch_scope", $base + ["search" => "cafe"], $this->reader, [$this->registers[1]], 3);
        $this->restrict(null);

        // Names are current relational data, including historical movements, not snapshots at movement creation.
        DB::table("cash_registers")->where("id", $this->registers[0])->update(["name" => "Caja NUEVO_RENOMBRE café", "code" => "NEW_CODE\\_%"]);
        DB::table("users")->where("id", $this->writers[3])->update(["name" => "Usuario NUEVO_RESPONSABLE café"]);

        foreach(["Ñandú", "CÓD", "NUEVO_RENOMBRE", "NEW_CODE", "Renombrable antiguo", "NUEVO_RESPONSABLE"] as $index => $term) $this->compare("rename_".$index, $base + ["search" => $term], $this->admin, null, 3);

        // Exercise database-maintained virtual values without Eloquent observers or per-row callbacks.
        $bulkIds = array_slice(array_keys($this->labels), 0, 2);
        DB::table("cash_movements")->whereIn("id", $bulkIds)->update(["reference" => "BULK_REFERENCE café", "note" => str_repeat("Ω", 513)." BULK_NOTE_TAIL"]);
        $this->compare("bulk_reference", $base + ["search" => "BULK_REFERENCE"], $this->admin, null, 3);
        $this->compare("bulk_note_long", $base + ["search" => "BULK_NOTE_TAIL"], $this->admin, null, 3);
        $deepIds = array_keys(array_filter($this->labels, static fn($label) => str_starts_with($label, "deep_note_")));
        DB::table("cash_movements")->whereIn("id", $deepIds)->update(["note" => "SHORT_AFTER_BULK"]);
        $this->compare("bulk_long_to_short", $base + ["search" => "SHORT_AFTER_BULK"], $this->admin, null, 3);
        $this->compare("bulk_old_tail_removed", $base + ["search" => "DEEP_NEEDLE"], $this->admin, null, 3);

        // The base migration owns the 512-character prefix and database-maintained flags.
        $generated = DB::table("cash_movements")->where("payment_method_id", $this->payment)->get(["id", "reference", "note", "search_note_prefix", "search_note_is_long", "search_text_is_ascii", "search_reference_ascii", "search_note_ascii"]);

        foreach($generated as $row) {

            $this->same($row->note === null ? null : mb_substr($row->note, 0, 512, "UTF-8"), $row->search_note_prefix, "virtual prefix contents ".$row->id);
            $this->same($row->note !== null && mb_strlen($row->note, "UTF-8") > 512 ? 1 : 0, (int) $row->search_note_is_long, "virtual long flag ".$row->id);
            $ascii = ($row->reference === null || strlen($row->reference) === mb_strlen($row->reference, "UTF-8")) && ($row->note === null || strlen($row->note) === mb_strlen($row->note, "UTF-8"));
            $this->same($ascii ? 1 : 0, (int) $row->search_text_is_ascii, "virtual ASCII flag ".$row->id);
            $this->same($ascii && $row->reference !== null ? strtolower($row->reference) : null, $row->search_reference_ascii, "virtual ASCII reference ".$row->id);
            $this->same($ascii && $row->note !== null ? strtolower(mb_substr($row->note, 0, 512, "UTF-8")) : null, $row->search_note_ascii, "virtual ASCII note ".$row->id);
            $this->generatedColumnsChecked++;

        }

        $this->http->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, ShareTenantAnnouncements::class]);
        $this->http->actingAs($this->admin);
        $filters = $base + ["search" => "cafe"];
        $first = $this->http("cash_movements.list", $filters)->json("data");
        $this->same(array_slice($this->oracle($filters), 0, 3), array_column($first["data"], "id"), "HTTP first page");

        if($first["next_cursor"] !== null) {

            $second = $this->http("cash_movements.list", $filters, 200, $first["next_cursor"])->json("data");
            $this->same(array_slice($this->oracle($filters), 3, 3), array_column($second["data"], "id"), "HTTP second page");
            $back = $this->http("cash_movements.list", $filters, 200, $second["prev_cursor"])->json("data");
            $this->same(array_column($first["data"], "id"), array_column($back["data"], "id"), "HTTP previous page");
            $this->http("cash_movements.list", $base + ["search" => "jose"], 422, $first["next_cursor"])->assertJsonValidationErrors("cursor");
            $this->checks++;
            $this->http->actingAs($this->reader);
            $this->http("cash_movements.list", $filters, 422, $first["next_cursor"])->assertJsonValidationErrors("cursor");
            $this->checks++;

        }

        $this->http->actingAs($this->reader);
        $this->restrict([$this->registers[0], $this->registers[1]]);
        $wide = $this->http("cash_movements.list", $base + ["search" => "%"])->json("data");
        $last = $wide["data"][count($wide["data"]) - 1];
        $this->restrict([$this->registers[0]]);
        $this->http->actingAs($this->reader);
        $narrow = $this->http("cash_movements.list", $base + ["search" => "%"], 200, $wide["next_cursor"])->json("data");
        $this->same(array_slice($this->oracle($base + ["search" => "%"], [$this->registers[0]], ["occurred_at" => $last["occurred_at"], "id" => $last["id"]]), 0, 3), array_column($narrow["data"], "id"), "HTTP changed scope with existing token");
        $this->http("cash_movements.list", $base + ["search" => "%", "cash_register_id" => $this->registers[1]], 403);
        $this->http->actingAs($this->denied);
        $this->http("cash_movements.list", $filters, 403);
        $this->http("cash_movements.export", $filters, 403);
        $this->http->actingAs($this->admin);
        $this->http("cash_movements.list", $base + ["search" => str_repeat("a", 121)], 422)->assertJsonValidationErrors("filter.search");
        $this->checks++;
        $csv = $this->http("cash_movements.export", $filters, 200, "ignored-invalid-cursor")->streamedContent();
        $csvRows = array_map(static fn($line) => str_getcsv($line, ";"), preg_split("/\r?\n/", trim($csv)));
        $expectedCsv = array_map(static fn($row) => [$row->occurred_at, (string) ($row->reference ?? "")], DB::table("cash_movements")->whereIn("id", $this->oracle($filters))->orderByDesc("occurred_at")->orderByDesc("id")->get(["occurred_at", "reference"])->all());
        $this->same($expectedCsv, array_map(static fn($row) => [$row[0], $row[5]], array_slice($csvRows, 1)), "HTTP CSV complete filtered rows, not cursor subset");

        return [
            "result" => "PASS", "checks" => $this->checks, "service_page_calls" => $this->serviceCalls, "http_calls" => $this->httpCalls,
            "fixture_movement_count" => count($this->labels), "deep_note_prefix_bytes" => 60000,
            "generated_columns_checked" => $this->generatedColumnsChecked,
            "oracle" => "Original parameterized SQL LIKE-contains/reference/note/register.name/code/user.name; original PHP truthiness; MySQL collation and LIKE escaping; no product search builder or index reused.",
            "cases" => $this->cases,
        ];

    }

}

$sourcePaths = [
    "app/Services/System/Finance/CashSessionService.php", "app/Services/System/Finance/CashMovementService.php", "app/Services/System/Finance/MiscExpenseService.php",
    "app/Services/System/Finance/CashMovementSearch.php", "app/Services/System/Finance/CashSessionSearch.php", "app/Services/System/Finance/MiscExpenseSearch.php",
    "app/Services/System/Finance/CashLikePattern.php", "app/Services/System/Finance/CashTextCandidates.php",
    "app/Services/System/Finance/CashCursorPagination.php", "app/Services/System/Finance/CashCursorPaginator.php", "app/Services/System/Finance/CashSessionProjection.php", "app/Services/System/Finance/CashRegisterAccess.php",
    "app/Services/System/Base/CompanyReferenceDataService.php", "app/Services/System/Organizations/AccessScopeService.php",
    "app/Models/System/Finance/CashSession.php", "app/Models/System/Finance/CashSessionPayment.php", "app/Models/System/Finance/CashMovement.php", "app/Models/System/Finance/MiscExpense.php",
    "app/Models/System/Finance/CashRegister.php", "app/Models/System/Finance/PaymentMethod.php", "app/Models/System/Finance/MiscExpenseCategory.php",
    "app/Models/System/Organizations/User.php", "app/Models/System/Organizations/Branch.php", "app/Models/System/General/Currency.php",
    "database/migrations/2024_02_11_223124_create_init_companies_table.php", "database/migrations/2026_07_14_000001_create_expenses_industries_and_quotations_tables.php",
];
$sourceHashes = static function() use ($root, $sourcePaths): array {

    $hashes = [];

    foreach($sourcePaths as $path) {

        $hash = hash_file("sha256", $root."/".$path);

        if(!is_string($hash)) throw new RuntimeException("Could not fingerprint the declared workspace source: ".$path);
        $hashes[$path] = $hash;

    }

    return $hashes;

};
$sourcesBefore = $sourceHashes();
ob_start();
$harness = new CashSearchHttpHarness("smoke");
$harness->boot();
config(["database.connections.mysql.url" => null]);
DB::purge("mysql");
$connection = DB::connection();
$database = $connection->selectOne("SELECT DATABASE() AS db")->db;
$host = (string) $connection->getConfig("host");

if($database !== "blapos_testing" || !in_array($host, ["127.0.0.1", "localhost", "::1"], true)) {

    fwrite(STDERR, "This regression requires the existing local blapos_testing database. No writes were made.\n");
    $harness->stop();
    exit(1);

}

$connection->beginTransaction();
$report = ["recorded_at" => gmdate(DATE_ATOM), "database" => $database, "product_source_sha256" => $sourcesBefore["app/Services/System/Finance/CashMovementService.php"], "product_sources_sha256" => $sourcesBefore];
$failed = false;

try {

    $report["mode"] = "migration_schema";
    $report["indexes"] = DB::select("SHOW INDEX FROM cash_movements");
    $report["environment"] = (array) DB::selectOne("SELECT VERSION() AS mysql_version, @@collation_connection AS connection_collation, @@SESSION.sql_mode AS sql_mode");
    $report["columns"] = DB::select("SELECT TABLE_NAME, COLUMN_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND ((TABLE_NAME = 'cash_movements' AND COLUMN_NAME IN ('reference','note')) OR (TABLE_NAME = 'cash_registers' AND COLUMN_NAME IN ('name','code')) OR (TABLE_NAME = 'users' AND COLUMN_NAME = 'name'))");
    $report += (new CashSearchEquivalence($harness))->run();

}catch(Throwable $exception) {

    $failed = true;
    $report += ["result" => "FAIL", "error" => get_class($exception).": ".$exception->getMessage(), "trace" => $exception->getTraceAsString()];

}finally {

    while($connection->transactionLevel() > 0) $connection->rollBack();
    $report["rolled_back"] = true;
    $harness->stop();

}
$report["product_sources_sha256_after"] = $sourceHashes();
$report["product_sources_unchanged"] = $sourcesBefore === $report["product_sources_sha256_after"];

if(!$report["product_sources_unchanged"]) {

    $failed = true;
    $report["result"] = "FAIL";
    $report["source_integrity_error"] = "A declared product source changed during the movement equivalence regression.";

}

file_put_contents($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL, LOCK_EX);
echo json_encode(array_diff_key($report, array_flip(["cases", "columns", "trace"])), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
