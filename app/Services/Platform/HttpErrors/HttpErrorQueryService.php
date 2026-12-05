<?php

declare(strict_types=1);

namespace App\Services\Platform\HttpErrors;

use App\Models\System\Tenancy\{PlatformUser, TenantDatabase};
use App\Services\Security\HttpErrors\{HttpErrorConnectionFactory};
use Carbon\{CarbonImmutable};
use Illuminate\Support\{Str};
use PDO;
use PDOException;
use RuntimeException;

/** Platform selects one trusted source. Reading it never changes the application's tenant context. */
final class HttpErrorQueryService {

    private const LIST_COLUMNS = "id,error_uuid,occurred_at,status,method,route_name,route_template";

    public function __construct(private readonly HttpErrorConnectionFactory $connections, private readonly HttpErrorCursor $cursors) {
    }

    public function paginate(PlatformUser $actor, array $filters, ?string $tenantUuid = null): array {

        $this->authorize($actor);
        $tenant = $this->tenant($tenantUuid);
        $context = $this->context($tenant);
        $normalized = $this->filters($filters);
        $perPage = max(1, min(50, (int) ($filters["per_page"] ?? 25)));
        $fingerprint = $this->fingerprint($actor, "records", $context["id"], $normalized + ["per_page" => $perPage]);
        $cursor = $this->cursors->decode($filters["cursor"] ?? null, $fingerprint, "records");
        $pdo = null;

        try {

            $pdo = $this->connection($tenant);
            $snapshot = $cursor["snapshot"] ?? (string) ($this->rows($pdo, "SELECT id FROM http_exceptions ORDER BY id DESC LIMIT 1")[0]["id"] ?? "0");
            [$where, $bindings] = $this->predicates($normalized, $snapshot);

            $previous = ($cursor["direction"] ?? "next") === "previous";
            $ascending = ($normalized["sort_direction"] ?? "desc") === "asc";
            $readAscending = $ascending !== $previous;

            if($cursor !== null) {

                $operator = $readAscending ? ">" : "<";
                $where[] = "(occurred_at".$operator."? OR (occurred_at=? AND id".$operator."?))";
                $bindings[] = $cursor["position"]["occurred_at"];
                $bindings[] = $cursor["position"]["occurred_at"];
                $bindings[] = $cursor["position"]["id"];

            }

            $order = $readAscending ? "ASC" : "DESC";
            $records = $this->rows($pdo, "SELECT ".self::LIST_COLUMNS." FROM http_exceptions WHERE ".implode(" AND ", $where)
                ." ORDER BY occurred_at ".$order.",id ".$order." LIMIT ".($perPage + 1), $bindings);

        }catch(PDOException|RuntimeException $failure) {

            throw new HttpErrorQueryUnavailable("http_error_source_unavailable", 0, $failure);

        }finally {

            $pdo = null;

        }

        $extra = count($records) > $perPage;

        if($extra) array_pop($records);
        if($previous) $records = array_reverse($records);

        $hasNext = $records !== [] && ($previous || $extra);
        $hasPrevious = $records !== [] && ($previous ? $extra : $cursor !== null);
        $expires = $cursor["expires"] ?? time() + 3600;
        $next = $hasNext ? $this->cursors->encode($fingerprint, "records", $snapshot, $this->position($records[array_key_last($records)]), "next", $expires) : null;
        $before = $hasPrevious ? $this->cursors->encode($fingerprint, "records", $snapshot, $this->position($records[0]), "previous", $expires) : null;

        return [
            "data" => array_map(fn(array $record) => $this->serialize($record), $records), "context" => $context,
            "meta" => ["next_cursor" => $next, "previous_cursor" => $before, "per_page" => $perPage, "has_more" => $hasNext, "timezone" => $this->timezone()],
        ];

    }

    /** Freeze the same canonical filters and source used by the explorer, without its page cursor. */
    public function exportSnapshot(PlatformUser $actor, array $filters, ?string $tenantUuid = null): array {

        $this->authorize($actor);
        $tenant = $this->tenant($tenantUuid);
        $pdo = null;

        try {

            $pdo = $this->connection($tenant);
            $snapshot = (string) ($this->rows($pdo, "SELECT id FROM http_exceptions ORDER BY id DESC LIMIT 1")[0]["id"] ?? "0");

            return ["snapshot" => $snapshot, "filters" => $this->filters($filters), "context" => $this->context($tenant), "source_fingerprint" => $this->sourceFingerprint($tenant)];

        }catch(PDOException|RuntimeException $failure) {

            throw new HttpErrorQueryUnavailable("http_error_source_unavailable", 0, $failure);

        }finally {

            $pdo = null;

        }

    }

    /** A bounded projection; no total count, OFFSET, model hydration or tenant-context mutation. */
    public function exportBatch(PlatformUser $actor, array $filters, ?string $tenantUuid, string $snapshot, ?array $position, int $limit, string $sourceFingerprint): array {

        $this->authorize($actor);
        $tenant = $this->tenant($tenantUuid);
        if(!hash_equals($sourceFingerprint, $this->sourceFingerprint($tenant))) throw new HttpErrorExportFailure("source_changed");
        $pdo = null;
        [$where, $bindings] = $this->predicates($filters, $snapshot);
        $ascending = ($filters["sort_direction"] ?? "desc") === "asc";

        if($position !== null) {

            $operator = $ascending ? ">" : "<";
            $where[] = "(occurred_at".$operator."? OR (occurred_at=? AND id".$operator."?))";
            array_push($bindings, $position["occurred_at"], $position["occurred_at"], $position["id"]);

        }

        try {

            $pdo = $this->connection($tenant);
            $order = $ascending ? "ASC" : "DESC";
            $records = $this->rows($pdo, "SELECT ".self::LIST_COLUMNS.",exception_class,source_file,source_line FROM http_exceptions WHERE ".implode(" AND ", $where)
                ." ORDER BY occurred_at ".$order.",id ".$order." LIMIT ".max(1, min(1000, $limit)), $bindings);

            return ["data" => array_map(fn(array $record) => $this->serialize($record, true), $records),
                "position" => $records === [] ? $position : $this->position($records[array_key_last($records)])];

        }catch(PDOException|RuntimeException $failure) {

            throw new HttpErrorQueryUnavailable("http_error_source_unavailable", 0, $failure);

        }finally {

            $pdo = null;

        }

    }

    private function predicates(array $filters, string $snapshot): array {

        $where = ["id<=?"];
        $bindings = [$snapshot];

        if($filters["uuid"] !== null) {

            $where[] = "error_uuid=?";
            $bindings[] = hex2bin(str_replace("-", "", $filters["uuid"]));

        }

        if($filters["code"] !== null) {

            $where[] = "status=?";
            $bindings[] = $filters["code"];

        }

        foreach(["from_utc" => ">=", "until_utc" => "<"] as $field => $operator) {

            if($filters[$field] !== null) {

                $where[] = "occurred_at".$operator."?";
                $bindings[] = $filters[$field];

            }

        }

        return [$where, $bindings];

    }

    public function find(PlatformUser $actor, string $uuid, ?string $tenantUuid = null): array {

        $this->authorize($actor);
        abort_unless(Str::isUuid($uuid), 404);
        $tenant = $this->tenant($tenantUuid);
        $pdo = null;

        try {

            $pdo = $this->connection($tenant);
            $records = $this->rows($pdo, "SELECT ".self::LIST_COLUMNS.",exception_class,source_file,source_line FROM http_exceptions WHERE error_uuid=? LIMIT 1", [hex2bin(str_replace("-", "", $uuid))]);

        }catch(PDOException|RuntimeException $failure) {

            throw new HttpErrorQueryUnavailable("http_error_source_unavailable", 0, $failure);

        }finally {

            $pdo = null;

        }

        abort_if($records === [], 404, "El error no está disponible en este origen.");

        return ["data" => $this->serialize($records[0], true), "context" => $this->context($tenant)];

    }

    public function tenantOptions(PlatformUser $actor, array $filters): array {

        $this->authorize($actor);
        $search = trim((string) ($filters["q"] ?? ""));
        $perPage = max(1, min(25, (int) ($filters["per_page"] ?? 25)));
        $fingerprint = $this->fingerprint($actor, "tenantOptions", null, ["q" => $search, "per_page" => $perPage]);
        $cursor = $this->cursors->decode($filters["cursor"] ?? null, $fingerprint, "tenantOptions");

        try {

            $snapshot = $cursor["snapshot"] ?? (string) (TenantDatabase::query()->orderByDesc("id")->value("id") ?? "0");
            $query = TenantDatabase::query()->select(["id", "public_id", "slug", "status"])->where("id", "<=", $snapshot);

            if($search !== "") {

                if(Str::isUuid($search)) $query->where("public_id", strtolower($search));
                else $query->whereRaw("slug LIKE ? ESCAPE '!'", [strtr($search, ["!" => "!!", "%" => "!%", "_" => "!_"])."%"]);

            }

            if($cursor !== null) {

                $query->where(function($query) use ($cursor): void {

                    $query->where("slug", ">", $cursor["position"]["slug"])->orWhere(function($query) use ($cursor): void {

                        $query->where("slug", $cursor["position"]["slug"])->where("id", ">", $cursor["position"]["id"]);

                    });

                });

            }

            $tenants = $query->orderBy("slug")->orderBy("id")->limit($perPage + 1)->get();

        }catch(PDOException $failure) {

            throw new HttpErrorQueryUnavailable("http_error_registry_unavailable", 0, $failure);

        }

        $hasMore = $tenants->count() > $perPage;
        $tenants = $tenants->take($perPage)->values();
        $last = $tenants->last();
        $next = $hasMore ? $this->cursors->encode($fingerprint, "tenantOptions", $snapshot, ["slug" => $last->slug, "id" => (string) $last->id], "next", $cursor["expires"] ?? null) : null;

        return [
            "data" => $tenants->map(fn(TenantDatabase $tenant) => ["id" => $tenant->public_id, "label" => $tenant->slug, "status" => $this->status($tenant)])->all(),
            "meta" => ["next_cursor" => $next, "has_more" => $hasMore, "per_page" => $perPage],
        ];

    }

    private function authorize(PlatformUser $actor): void {

        abort_unless($actor->status === "active" && (int) $actor->getKey() > 0 && (int) $actor->session_version > 0, 403);

    }

    private function tenant(?string $uuid): ?TenantDatabase {

        if($uuid === null) return null;

        abort_unless(Str::isUuid($uuid), 404);

        try {

            return TenantDatabase::query()->select(["id", "public_id", "slug", "database_name", "status"])->where("public_id", strtolower($uuid))->firstOrFail();

        }catch(PDOException $failure) {

            throw new HttpErrorQueryUnavailable("http_error_registry_unavailable", 0, $failure);

        }

    }

    private function context(?TenantDatabase $tenant): array {

        return $tenant === null ? ["type" => "central", "id" => null, "label" => "Plataforma central", "status" => null]
            : ["type" => "tenant", "id" => $tenant->public_id, "label" => $tenant->slug, "status" => $this->status($tenant)];

    }

    private function status(TenantDatabase $tenant): string {

        return (string) $tenant->getRawOriginal("status");

    }

    private function connection(?TenantDatabase $tenant): PDO {

        return $this->connections->connect($this->connectionSettings($tenant));

    }

    private function sourceFingerprint(?TenantDatabase $tenant): string {

        $settings = $this->connectionSettings($tenant);

        return hash("sha256", json_encode([$tenant?->public_id, $settings["driver"] ?? null, $settings["host"] ?? null,
            $settings["port"] ?? null, $settings["unix_socket"] ?? null, $settings["database"] ?? null], JSON_THROW_ON_ERROR));

    }

    private function connectionSettings(?TenantDatabase $tenant): array {

        $type = $tenant === null ? "landlord" : "tenant";
        $name = (string) config("tenancy.".$type."_connection", $type);
        $settings = config("database.connections.".$name);

        if(!is_array($settings)) throw new RuntimeException("missing_error_connection");

        $settings = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration($settings);

        if($tenant !== null) {

            $database = (string) $tenant->getRawOriginal("database_name");

            if(preg_match("/^[a-zA-Z0-9_]+\$/D", $database) !== 1
                || (config("tenancy.enforce_database_prefix", true) && !str_starts_with($database, (string) config("tenancy.database_prefix", "blapos_tenant_")))) throw new RuntimeException("invalid_error_tenant_registry");

            $settings["database"] = $database;
            $settings["url"] = null;

        }

        return $settings;

    }

    private function filters(array $filters): array {

        // Keep the implicit descending fingerprint compatible with existing cursor URLs.
        $sort = ($filters["sort_direction"] ?? null) === "asc" ? ["sort_direction" => "asc"] : [];
        return [
            "uuid" => empty($filters["uuid"]) ? null : strtolower(trim((string) $filters["uuid"])),
            "code" => isset($filters["code"]) && $filters["code"] !== "" ? (int) $filters["code"] : null,
            "from_utc" => empty($filters["date_from"]) ? null : CarbonImmutable::parse($filters["date_from"], $this->timezone())->startOfDay()->utc()->format("Y-m-d H:i:s.u"),
            "until_utc" => empty($filters["date_to"]) ? null : CarbonImmutable::parse($filters["date_to"], $this->timezone())->startOfDay()->addDay()->utc()->format("Y-m-d H:i:s.u"),
            "timezone" => $this->timezone(),
        ] + $sort;

    }

    private function fingerprint(PlatformUser $actor, string $purpose, ?string $tenantUuid, array $filters): string {

        return $this->cursors->fingerprint(["purpose" => $purpose, "actor" => (string) $actor->getKey(), "session_version" => (int) $actor->session_version, "tenant" => $tenantUuid, "filters" => $filters]);

    }

    private function rows(PDO $pdo, string $sql, array $bindings = []): array {

        $statement = $pdo->prepare($sql);

        try {

            $statement->execute($bindings);

            return $statement->fetchAll(PDO::FETCH_ASSOC);

        }finally {

            $statement->closeCursor();

        }

    }

    private function position(array $record): array {

        return ["occurred_at" => CarbonImmutable::parse($record["occurred_at"], "UTC")->format("Y-m-d H:i:s.u"), "id" => (string) $record["id"]];

    }

    private function serialize(array $record, bool $detail = false): array {

        $hex = bin2hex($record["error_uuid"]);
        $result = [
            "uuid" => substr($hex, 0, 8)."-".substr($hex, 8, 4)."-".substr($hex, 12, 4)."-".substr($hex, 16, 4)."-".substr($hex, 20),
            "status" => (int) $record["status"], "occurred_at" => CarbonImmutable::parse($record["occurred_at"], "UTC")->toJSON(),
            "method" => $record["method"], "route_name" => $record["route_name"], "route_template" => $record["route_template"],
        ];

        if($detail) $result += ["exception_class" => $record["exception_class"], "source_file" => $record["source_file"], "source_line" => $record["source_line"] === null ? null : (int) $record["source_line"]];

        return $result;

    }

    private function timezone(): string {

        return (string) config("app.timezone", "America/Lima");

    }

}
