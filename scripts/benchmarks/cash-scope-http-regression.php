<?php

declare(strict_types=1);

/** Opt-in HTTP permissions/scope regression. Fixtures are rolled back; no schema or index changes. */
use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, ShareTenantAnnouncements, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Finance\{CashCursorPagination};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Pagination\{Cursor};
use Illuminate\Support\Facades\{DB};

$options = getopt("", ["run", "report:"]);
$root = dirname(__DIR__, 2);

if(!isset($options["run"]) || is_file($root."/bootstrap/cache/config.php")) {

    fwrite(STDERR, "Use --run with uncached configuration. Only the existing local blapos_testing database is permitted.\n");
    exit(1);

}

$reportPath = (string) ($options["report"] ?? $root."/storage/logs/cash-scope-http-regression.json");

if(realpath(dirname($reportPath)) !== realpath($root."/storage/logs") || !str_ends_with($reportPath, ".json")) {

    fwrite(STDERR, "The JSON report must be directly under storage/logs. No database was connected.\n");
    exit(1);

}

foreach(["APP_ENV" => "testing", "DB_CONNECTION" => "mysql", "DB_DATABASE" => "blapos_testing", "CACHE_DRIVER" => "array", "SESSION_DRIVER" => "array", "QUEUE_CONNECTION" => "sync", "MAIL_MAILER" => "array"] as $key => $value) {

    putenv($key."=".$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;

}

require $root."/vendor/autoload.php";

final class CashScopeHttpHarness extends Tests\TestCase {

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

final class CashScopeHttpRegression {

    private const ENTITIES = [
        "sessions" => ["route" => "cash_sessions.list", "module" => "cash_sessions.index", "table" => "cash_sessions", "date" => "opened_at"],
        "movements" => ["route" => "cash_movements.list", "module" => "cash_movements.index", "table" => "cash_movements", "date" => "occurred_at"],
        "miscExpenses" => ["route" => "misc_expenses.list", "module" => "misc_expenses.index", "table" => "misc_expenses", "date" => "expense_date"],
    ];

    private int $checks = 0;
    private int $requests = 0;
    private bool $capture = false;
    private array $queries = [];
    private array $statuses = [];
    private array $cases = [];
    private array $branches = [];
    private array $registers = [];
    private array $sessions = [];
    private array $modules = [];
    private array $fixtureCounts = ["sessions" => 0, "movements" => 0, "miscExpenses" => 0];
    private array $tokens = [];
    private string $marker;
    private int $payment;
    private int $otherPayment;
    private User $admin;
    private User $reader;
    private User $peer;
    private User $denied;
    private ?array $allowedRegisters = null;
    private ?array $allowedBranches = null;

    public function __construct(private readonly CashScopeHttpHarness $http) {
    }

    private function same(mixed $expected, mixed $actual, string $label): void {

        $this->checks++;

        if($expected !== $actual) throw new RuntimeException($label." expected=".json_encode($expected)." actual=".json_encode($actual));

    }

    private function fixture(): void {

        $this->http->provision();
        $this->admin = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->marker = "SCOPEHTTP".bin2hex(random_bytes(5));
        DB::table("companies_sub_sections")->update(["status" => "active"]);
        CompanySectionService::clearTenantCache();
        RolePermissionService::clearRoleCache((int) $this->admin->role_id);
        $branch = (array) DB::table("branches")->first();
        unset($branch["id"]);

        foreach(["A", "B"] as $name) {

            $this->branches[] = DB::table("branches")->insertGetId(array_replace($branch, ["internal_code" => $this->marker.$name, "name" => $this->marker.$name]));

        }

        foreach([0, 0, 1, 1] as $index => $branchIndex) {

            $this->registers[] = DB::table("cash_registers")->insertGetId(["branch_id" => $this->branches[$branchIndex], "name" => $this->marker." caja ".$index, "code" => $this->marker."R".$index, "is_main" => false, "status" => "active", "created_by" => $this->admin->id]);

        }

        $role = DB::table("roles")->insertGetId(["slug" => $this->marker."reader", "name" => "Scope reader", "branch_scope_mode" => "all", "cash_register_scope_mode" => "all", "status" => "active"]);

        $deniedRole = DB::table("roles")->insertGetId(["slug" => $this->marker."denied", "name" => "Scope denied", "status" => "active"]);

        foreach(self::ENTITIES as $entity => $definition) {

            $this->modules[$entity] = (int) DB::table("sub_sections")->where("dom_route", $definition["module"])->value("id");
            $this->same(true, $this->modules[$entity] > 0, "module is provisioned ".$entity);
            DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => $this->modules[$entity], "actions" => json_encode(["view", "export"]), "status" => "active"]);

        }
        $user = $this->admin->getRawOriginal();
        unset($user["id"]);

        foreach(["reader" => $role, "peer" => $role, "denied" => $deniedRole] as $name => $roleId) {

            $id = DB::table("users")->insertGetId(array_replace($user, ["name" => $this->marker." ".$name, "email" => $this->marker.$name."@example.test", "document_number" => $this->marker.$name, "role_id" => $roleId, "branch_scope_mode" => "inherit", "cash_register_scope_mode" => "inherit"]));
            $this->{$name} = User::findOrFail($id);

        }
        $method = (array) DB::table("payment_methods")->first();

        $this->otherPayment = (int) $method["id"];
        unset($method["id"]);
        $this->payment = DB::table("payment_methods")->insertGetId(array_replace($method, ["code" => $this->marker, "name" => $this->marker]));
        $currency = (int) DB::table("currencies")->where("code", "PEN")->value("id");

        foreach(array_slice($this->registers, 0, 3) as $index => $register) {

            for($offset = 0; $offset < 8; $offset++) {

                $branchId = $this->branches[$index === 2 ? 1 : 0];
                $status = $offset === 0 ? "open" : ($offset === 7 ? "canceled" : "closed");
                $time = "2030-04-10 ".sprintf("%02d", 8 + intdiv($offset, 3)).":00:00";
                $responsible = $offset % 2 ? $this->admin->id : $this->reader->id;
                $session = DB::table("cash_sessions")->insertGetId(["branch_id" => $branchId, "cash_register_id" => $register, "opened_by" => $responsible, "closed_by" => $status === "open" ? null : $this->peer->id, "opened_at" => $time, "closed_at" => $status === "open" ? null : "2030-04-10 18:00:00", "status" => $status, "observation" => $this->marker." session ".$offset, "opening_amount" => "10.125", "expected_amount" => "12.250", "counted_amount" => "12.250", "difference_amount" => "0.000", "created_by" => $this->admin->id]);
                $this->sessions[$index][] = $session;
                $this->fixtureCounts["sessions"]++;
                DB::table("cash_session_payments")->insert(["cash_session_id" => $session, "payment_method_id" => $this->otherPayment, "payment_method_name" => "Scope payment snapshot", "expected_amount" => "12.250", "counted_amount" => "12.250", "difference_amount" => "0.000", "created_by" => $this->admin->id]);

                foreach(["income", "expense"] as $part => $type) {

                    DB::table("cash_movements")->insert(["branch_id" => $branchId, "cash_session_id" => $session, "payment_method_id" => $part ? $this->payment : $this->otherPayment, "user_id" => $responsible, "movement_type" => $type, "amount" => $part ? "-1.125" : "13.375", "reference" => $this->marker." move ".$session." ".$part, "note" => "Scoped reference", "occurred_at" => $time, "status" => $part && $offset % 3 === 0 ? "canceled" : "active", "created_by" => $this->admin->id]);
                    $this->fixtureCounts["movements"]++;

                }

                DB::table("misc_expenses")->insert(["branch_id" => $branchId, "cash_session_id" => $session, "payment_method_id" => $this->payment, "currency_id" => $currency, "responsible_user_id" => $responsible, "expense_date" => "2030-04-10", "reference" => $this->marker." linked ".$session, "concept" => $this->marker." linked expense ".$offset, "description" => "Scoped expense detail", "observation" => "Scoped observation", "amount" => "1.125", "status" => $offset % 3 === 0 ? "canceled" : "active", "created_by" => $this->admin->id]);

                $this->fixtureCounts["miscExpenses"]++;

            }

        }

        foreach([null, $this->branches[0], $this->branches[1]] as $branchId) {

            DB::table("misc_expenses")->insert(["branch_id" => $branchId, "cash_session_id" => null, "currency_id" => $currency, "expense_date" => "2030-04-10", "reference" => $this->marker." shared", "concept" => $this->marker." shared expense", "amount" => "2.125", "status" => "active", "created_by" => $this->admin->id]);
            $this->fixtureCounts["miscExpenses"]++;

        }

        foreach($this->branches as $branchId) {

            DB::table("cash_movements")->insert(["branch_id" => $branchId, "cash_session_id" => null, "payment_method_id" => $this->payment, "user_id" => $this->admin->id, "movement_type" => "income", "amount" => "3.125", "reference" => $this->marker." sessionless", "occurred_at" => "2030-04-10 09:00:00", "status" => "active", "created_by" => $this->admin->id]);
            $this->fixtureCounts["movements"]++;

        }

    }

    private function filters(string $entity): array {

        return [($entity === "miscExpenses" ? "word" : "search") => $this->marker, "date_from" => "2030-04-10", "date_to" => "2030-04-10"];

    }

    private function scope(?array $registers, ?array $branches, ?array $effectiveRegisters): void {

        DB::table("users")->where("id", $this->reader->id)->update(["cash_register_scope_mode" => $registers === null ? "inherit" : "restricted", "branch_scope_mode" => $branches === null ? "inherit" : "restricted"]);
        DB::table("user_cash_registers")->where("user_id", $this->reader->id)->delete();
        DB::table("user_branches")->where("user_id", $this->reader->id)->delete();

        foreach($registers ?? [] as $id) DB::table("user_cash_registers")->insert(["user_id" => $this->reader->id, "cash_register_id" => $id, "status" => "active"]);

        foreach($branches ?? [] as $id) DB::table("user_branches")->insert(["user_id" => $this->reader->id, "branch_id" => $id, "status" => "active"]);
        AccessScopeService::clearUserCache((int) $this->reader->id);
        $this->reader->refresh();
        $this->allowedRegisters = $effectiveRegisters;
        $this->allowedBranches = $branches;

    }

    /** Independent SQL predicates; never uses list services, search projections or product query builders. */
    private function oracle(string $entity, array $filters, ?array $registers, ?array $branches): array {

        $where = [];
        $bindings = [];

        if($entity === "movements") $where[] = "x.status = 'active'";

        if($registers !== null) {

            $in = $registers ? "IN (".implode(",", array_fill(0, count($registers), "?")).")" : "IN (NULL)";

            if($entity === "sessions") $where[] = "x.cash_register_id ".$in;
            elseif($entity === "movements") $where[] = "EXISTS (SELECT 1 FROM cash_sessions s WHERE s.id=x.cash_session_id AND s.cash_register_id ".$in.")";
            else $where[] = "(x.cash_session_id IS NULL OR EXISTS (SELECT 1 FROM cash_sessions s WHERE s.id=x.cash_session_id AND s.cash_register_id ".$in."))";
            array_push($bindings, ...$registers);

        }

        if($entity === "miscExpenses" && $branches !== null) {

            $where[] = $branches ? "(x.branch_id IS NULL OR x.branch_id IN (".implode(",", array_fill(0, count($branches), "?"))."))" : "x.branch_id IS NULL";
            array_push($bindings, ...$branches);

        }
        $simple = $entity === "sessions" ? ["branch_id", "cash_register_id", "status"] : ($entity === "movements" ? ["branch_id", "cash_session_id", "payment_method_id", "user_id", "movement_type"] : ["branch_id", "status"]);

        foreach($simple as $column) {

            if(!empty($filters[$column])) {

                $where[] = "x.".$column." = ?";
                $bindings[] = $filters[$column];

            }

        }

        if($entity === "sessions" && !empty($filters["user_id"])) {

            $where[] = "(x.opened_by = ? OR x.closed_by = ?)";
            array_push($bindings, $filters["user_id"], $filters["user_id"]);

        }

        if($entity === "sessions" && !empty($filters["payment_method_id"])) {

            $where[] = "(EXISTS (SELECT 1 FROM cash_session_payments p WHERE p.cash_session_id=x.id AND p.payment_method_id=?) OR EXISTS (SELECT 1 FROM cash_movements m WHERE m.cash_session_id=x.id AND m.payment_method_id=? AND m.status='active'))";
            array_push($bindings, $filters["payment_method_id"], $filters["payment_method_id"]);

        }
        $word = $entity === "miscExpenses" ? trim((string) ($filters["word"] ?? "")) : ($filters["search"] ?? "");

        if($entity === "miscExpenses" ? $word !== "" : (bool) $word) {

            $pattern = "%".$word."%";

            if($entity === "sessions") {

                $where[] = "(x.observation LIKE ? OR EXISTS (SELECT 1 FROM cash_registers r WHERE r.id=x.cash_register_id AND (r.name LIKE ? OR r.code LIKE ?)) OR EXISTS (SELECT 1 FROM users u WHERE (u.id=x.opened_by OR u.id=x.closed_by) AND u.name LIKE ?))";
                array_push($bindings, $pattern, $pattern, $pattern, $pattern);

            }elseif($entity === "movements") {

                $where[] = "(x.reference LIKE ? OR x.note LIKE ? OR EXISTS (SELECT 1 FROM cash_sessions s JOIN cash_registers r ON r.id=s.cash_register_id WHERE s.id=x.cash_session_id AND (r.name LIKE ? OR r.code LIKE ?)) OR EXISTS (SELECT 1 FROM users u WHERE u.id=x.user_id AND u.name LIKE ?))";
                array_push($bindings, $pattern, $pattern, $pattern, $pattern, $pattern);

            }else {

                $where[] = "(x.concept LIKE ? OR x.reference LIKE ? OR x.description LIKE ? OR x.observation LIKE ?)";
                array_push($bindings, $pattern, $pattern, $pattern, $pattern);

            }

        }
        $date = self::ENTITIES[$entity]["date"];

        foreach(["date_from" => ">=", "date_to" => "<="] as $key => $operator) {

            if(!empty($filters[$key])) {

                $where[] = "x.".$date." ".$operator." ?";
                $bindings[] = $filters[$key].($entity === "miscExpenses" ? "" : ($key === "date_from" ? " 00:00:00" : " 23:59:59"));

            }

        }

        return DB::select("SELECT x.id, x.".$date." AS boundary_date FROM ".self::ENTITIES[$entity]["table"]." x WHERE ".implode(" AND ", $where)." ORDER BY x.".$date." DESC,x.id DESC", $bindings);

    }

    private function request(string $entity, array $filters, ?string $cursor = null, int $status = 200, array $extra = []) {

        $parameters = $entity === "miscExpenses" ? $filters : ["filter" => $filters];
        $parameters = array_replace($parameters, ["per_page" => 3], $cursor === null ? [] : ["cursor" => $cursor], $extra);
        $this->queries = [];
        $this->capture = true;

        try {

            $response = $this->http->getJson(route(self::ENTITIES[$entity]["route"], [], false)."?".http_build_query($parameters));

        }finally {

            $this->capture = false;

        }
        $this->requests++;

        $this->statuses[$response->getStatusCode()] = ($this->statuses[$response->getStatusCode()] ?? 0) + 1;
        $this->same($status, $response->getStatusCode(), "HTTP ".$entity." ".json_encode(array_keys($extra)));

        if($status === 200) {

            foreach($this->queries as $sql) {

                if(preg_match("/cash_sessions|cash_movements|misc_expenses/i", $sql)) $this->same(0, preg_match("/\bCOUNT\s*\(|\bOFFSET\b/i", $sql), "HTTP list no COUNT/OFFSET");

            }

        }

        return $response;

    }

    private function payload(string $entity, $response): array {

        if($entity !== "miscExpenses") $this->same(true, $response->json("bool"), "bool/data envelope");
        $page = $entity === "miscExpenses" ? $response->json() : $response->json("data");
        $this->same("cursor", $page["pagination_type"], "cursor contract");
        $this->same(count($page["data"]), $page["count"], "visible row count");
        $this->same(true, count($page["data"]) <= 3, "page size bound");

        foreach(["total", "last_page", "current_page", "from", "to"] as $key) $this->same(false, array_key_exists($key, $page), "no fictitious total ".$key);

        return $page;

    }

    private function compare(string $label, string $entity, array $filters, User $actor, ?array $registers, ?array $branches): array {

        $this->http->actingAs($actor);
        $expected = array_map(static fn($row) => (int) $row->id, $this->oracle($entity, $filters, $registers, $branches));
        $page = $this->payload($entity, $this->request($entity, $filters));
        $first = $page;
        $pages = [$page];
        $actual = array_map("intval", array_column($page["data"], "id"));

        while($page["next_cursor"] !== null) {

            $page = $this->payload($entity, $this->request($entity, $filters, $page["next_cursor"]));
            array_push($actual, ...array_map("intval", array_column($page["data"], "id")));
            $pages[] = $page;
            $this->same(true, count($pages) < 80, "finite fixture navigation");

        }
        $this->same($expected, $actual, $label." independent SQL IDs");

        for($index = count($pages) - 2; $index >= 0; $index--) {

            $page = $this->payload($entity, $this->request($entity, $filters, $page["prev_cursor"]));
            $this->same(array_column($pages[$index]["data"], "id"), array_column($page["data"], "id"), $label." previous");

        }
        $this->cases[$entity][$label] = ["matched" => count($expected), "forward_pages" => count($pages), "result" => "PASS"];

        return $first;

    }

    private function invalid(string $entity, array $filters, ?string $cursor, array $extra, string $field): void {

        $response = $this->request($entity, $filters, $cursor, 422, $extra);
        $this->same(true, array_key_exists($field, $response->json("errors") ?? []), "422 field ".$field);

    }

    public function run(): array {

        $this->fixture();
        $this->http->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, ShareTenantAnnouncements::class]);
        DB::listen(function($event): void {

            if($this->capture) $this->queries[] = $event->sql;

        });

        foreach(self::ENTITIES as $entity => $definition) {

            $filters = $this->filters($entity);
            $this->compare("admin_all", $entity, $filters, $this->admin, null, null);
            $this->scope(null, null, null);
            $wide = $this->compare("reader_all", $entity, $filters, $this->reader, null, null);
            $this->tokens[$entity] = $wide["next_cursor"];
            $this->same(true, is_string($wide["next_cursor"]), "fixture needs next cursor");
            $peer = $this->compare("peer_all", $entity, $filters, $this->peer, null, null);
            $this->http->actingAs($this->reader);
            $this->invalid($entity, $filters, $peer["next_cursor"], [], "cursor");
            $this->invalid($entity, $filters, "not-a-valid-cursor", [], "cursor");
            $token = $wide["next_cursor"];
            $this->invalid($entity, $filters, substr($token, 0, -1).($token[-1] === "A" ? "B" : "A"), [], "cursor");
            $this->invalid($entity, $filters, $token, ["per_page" => 4], "cursor");
            $changed = $filters;
            $changed[$entity === "miscExpenses" ? "word" : "search"] .= " changed";
            $this->invalid($entity, $changed, $token, [], "cursor");
            $this->invalid($entity, $filters, null, ["page" => 1], "page");
            $this->invalid($entity, $filters, null, ["per_page" => 101], "per_page");

            $context = app(TenantContext::class);
            $original = $context->get();

            try {

                $other = new TenantDatabase;
                $other->public_id = "scope-http-other-tenant";
                $context->set($other);
                $row = end($wide["data"]);
                $boundary = DB::selectOne("SELECT ".$definition["date"]." AS boundary_date FROM ".$definition["table"]." WHERE id = ?", [$row["id"]]);
                $foreign = CashCursorPagination::encode(new Cursor([$definition["date"] => $boundary->boundary_date, "id" => (string) $row["id"]], true), $entity, $filters, 3, (int) $this->reader->id);

            }finally {

                $context->set($original);

            }
            $this->invalid($entity, $filters, $foreign, [], "cursor");

            $last = end($wide["data"]);
            $boundary = DB::selectOne("SELECT ".$definition["date"]." AS boundary_date FROM ".$definition["table"]." WHERE id = ?", [$last["id"]]);
            $this->scope([$this->registers[0]], [$this->branches[0]], [$this->registers[0]]);
            $this->http->actingAs($this->reader);
            $narrow = $this->payload($entity, $this->request($entity, $filters, $token));
            $eligible = array_filter($this->oracle($entity, $filters, $this->allowedRegisters, $this->allowedBranches), function($row) use ($last, $boundary): bool {

                $date = $boundary->boundary_date;

                return strcmp($row->boundary_date, $date) < 0 || ($row->boundary_date === $date && (int) $row->id < (int) $last["id"]);

            });

            $this->same(array_slice(array_map(static fn($row) => (int) $row->id, array_values($eligible)), 0, 3), array_map("intval", array_column($narrow["data"], "id")), "changed scope reapplied to valid cursor");
            $this->compare("register_and_branch_restricted", $entity, $filters, $this->reader, $this->allowedRegisters, $this->allowedBranches);
            $forbidden = $this->request($entity, array_replace($filters, ["branch_id" => $this->branches[1]]), null, 403);

            if($entity === "miscExpenses") {

                $this->same("No tienes acceso a la sucursal seleccionada.", $forbidden->json("message"), "top-level branch context denial");

            }else {

                $this->same(false, $forbidden->json("bool"), "resource denied envelope");
                $this->same("No tienes permiso para operar con la sucursal, caja o almacén seleccionado.", $forbidden->json("msg"), "resource denied message");

            }

            if($entity !== "miscExpenses") $this->request($entity, array_replace($filters, ["cash_register_id" => $this->registers[2]]), null, 403);

            if($entity === "movements") $this->compare("foreign_session_filter_is_scoped_empty", $entity, array_replace($filters, ["cash_session_id" => $this->sessions[2][0]]), $this->reader, $this->allowedRegisters, $this->allowedBranches);

            $this->scope(null, [$this->branches[0]], [$this->registers[0], $this->registers[1]]);
            $this->compare("branch_hierarchy", $entity, $filters, $this->reader, $this->allowedRegisters, $this->allowedBranches);
            $this->scope([$this->registers[0], $this->registers[2]], [$this->branches[0]], [$this->registers[0]]);
            $this->compare("scope_intersection", $entity, $filters, $this->reader, $this->allowedRegisters, $this->allowedBranches);
            $this->scope([], [], []);
            $this->compare("empty_operational_scopes", $entity, $filters, $this->reader, [], []);
            $emptyFilters = $filters;
            $emptyFilters[$entity === "miscExpenses" ? "word" : "search"] .= " no-result";
            $empty = $this->compare("empty_result", $entity, $emptyFilters, $this->reader, [], []);
            $this->same([], $empty["data"], "empty payload");
            $this->scope(null, null, null);
            $this->http->actingAs($this->reader);
            DB::table("role_sub_sections")->where("role_id", $this->reader->role_id)->where("sub_section_id", $this->modules[$entity])->update(["status" => "inactive"]);
            RolePermissionService::clearRoleCache((int) $this->reader->role_id);
            $revoked = $this->request($entity, $filters, $token, 403);
            $this->same("No tienes permiso para realizar esta acción en el módulo.", $revoked->json("msg"), "revoked module message");

            foreach(array_diff(array_keys(self::ENTITIES), [$entity]) as $otherEntity) {

                $this->payload($otherEntity, $this->request($otherEntity, $this->filters($otherEntity)));

            }
            DB::table("role_sub_sections")->where("role_id", $this->reader->role_id)->where("sub_section_id", $this->modules[$entity])->update(["status" => "active"]);
            RolePermissionService::clearRoleCache((int) $this->reader->role_id);
            $this->http->actingAs($this->denied);
            $this->request($entity, $filters, null, 403);
            auth()->logout();
            $this->request($entity, $filters, null, 401);

        }

        $this->scope(null, null, null);

        $this->http->actingAs($this->reader);

        foreach(self::ENTITIES as $entity => $definition) {

            $other = $entity === "sessions" ? "movements" : "sessions";
            $this->invalid($entity, $this->filters($entity), $this->tokens[$other], [], "cursor");

        }
        $this->scope([$this->registers[0]], [$this->branches[0]], [$this->registers[0]]);

        foreach(["sessions" => ["status" => "closed", "payment_method_id" => $this->payment], "movements" => ["movement_type" => "expense", "payment_method_id" => $this->payment, "user_id" => $this->reader->id], "miscExpenses" => ["status" => "active", "branch_id" => $this->branches[0]]] as $entity => $extra) {

            $this->compare("combined_filters", $entity, array_replace($this->filters($entity), $extra), $this->reader, $this->allowedRegisters, $this->allowedBranches);

        }

        return ["result" => "PASS", "checks" => $this->checks, "http_requests" => $this->requests, "http_status_counts" => $this->statuses, "fixture_rows" => $this->fixtureCounts, "cases" => $this->cases,
            "methodology" => ["oracle" => "Independent parameterized SQL with explicit actor resource sets, original LIKE and date/ID ordering. No product list/search builder determines expected IDs.",
                "middleware" => "Actual router, authentication guard, module.permission, resource.scope, FormRequests, controllers, services and JSON. Host/tenant/session-version/announcement middleware disabled only to hold the harness on local blapos_testing.",
                "coverage" => "HTTP authorization, denied guest/module/resource, scope hierarchy/intersection/empty/change, invalid and foreign cursor contexts, bidirectional navigation and combined filters; this is a small functional fixture, not a scale/concurrency or login/session-security measurement.",
                "global_expenses" => "NULL branch and NULL session expenses remain visible under empty operational scopes, matching the established expense contract. Unrelated resource filters return403; nested foreign session filters are intersected by service scope and return an empty200."],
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

$harness = new CashScopeHttpHarness("smoke");

try {

    $harness->boot();
    config(["database.connections.mysql.url" => null]);
    DB::purge("mysql");
    $connection = DB::connection();
    $database = $connection->selectOne("SELECT DATABASE() AS db")->db;

}catch(Throwable $exception) {

    fwrite(STDERR, "Cannot open the existing local blapos_testing database. No fixtures were written.\n");
    exit(1);

}

if($database !== "blapos_testing" || !in_array((string) $connection->getConfig("host"), ["127.0.0.1", "localhost", "::1"], true)) {

    $harness->stop();
    fwrite(STDERR, "Only existing local blapos_testing is permitted; no fixture writes were made.\n");
    exit(1);

}
$tables = ["cash_sessions", "cash_movements", "misc_expenses"];

$before = [];

foreach($tables as $table) $before[$table] = DB::table($table)->count();
$connection->beginTransaction();
$report = ["recorded_at" => gmdate(DATE_ATOM), "database" => $database, "source_sha256" => [], "product_sources_sha256" => $sourcesBefore];

foreach(["CashSessionService", "CashMovementService", "CashMovementSearch", "MiscExpenseService", "CashCursorPagination"] as $class) $report["source_sha256"][$class] = $sourcesBefore["app/Services/System/Finance/".$class.".php"];
$failed = false;

try {

    $report += (new CashScopeHttpRegression($harness))->run();

}catch(Throwable $exception) {

    $failed = true;
    $report += ["result" => "FAIL", "error" => get_class($exception).": ".$exception->getMessage(), "trace" => $exception->getTraceAsString()];

}finally {

    while($connection->transactionLevel() > 0) $connection->rollBack();
    $report["rolled_back"] = true;
    $after = [];

    foreach($tables as $table) $after[$table] = DB::table($table)->count();
    $report["operational_row_counts_restored"] = $before === $after;

    if($before !== $after) $report["result"] = "FAIL";
    $failed = $failed || $before !== $after;
    $harness->stop();

}
$report["product_sources_sha256_after"] = $sourceHashes();
$report["product_sources_unchanged"] = $sourcesBefore === $report["product_sources_sha256_after"];

if(!$report["product_sources_unchanged"]) {

    $failed = true;
    $report["result"] = "FAIL";
    $report["source_integrity_error"] = "A declared product source changed during the HTTP regression.";

}
$encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;

$written = file_put_contents($reportPath, $encoded, LOCK_EX);

if($written === false || $written !== strlen($encoded)) throw new RuntimeException("The regression report could not be written.");
echo json_encode(array_diff_key($report, array_flip(["cases", "trace"])), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
