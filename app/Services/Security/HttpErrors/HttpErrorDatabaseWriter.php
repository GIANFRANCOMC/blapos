<?php

declare(strict_types=1);

namespace App\Services\Security\HttpErrors;

use Illuminate\Support\{Str};
use PDO;
use RuntimeException;
use Throwable;

/** Uses independent autocommit PDOs: no shared business transaction, connection or model observers. */
class HttpErrorDatabaseWriter {

    private array $connections = [];

    public function write(array $destination, array $records): void {

        if($records === []) return;

        // The trusted identity survives a broken database configuration. Recheck its registry entry on retry.
        // A missing/invalid identity stays blocked; it can never fall back to central or the default database.

        if(($destination["type"] ?? null) === "unresolved" && Str::isUuid($destination["tenant_uuid"] ?? "")) $destination["type"] = "tenant";

        $pdo = $this->connection($destination);
        $columns = ["error_uuid", "tenant_uuid", "occurred_at", "status", "method", "route_name", "route_template", "exception_class", "source_file", "source_line"];
        $bindings = [];
        $values = [];

        foreach($records as $record) {

            $this->validate($record);
            $values[] = "(".implode(",", array_fill(0, count($columns), "?")).")";
            $bindings[] = $this->binaryUuid($record["uuid"]);
            $bindings[] = $destination["type"] === "tenant" ? $this->binaryUuid($destination["tenant_uuid"]) : null;

            foreach(array_slice($columns, 2) as $column) $bindings[] = $record[$column] ?? null;

        }

        $sql = "INSERT INTO http_exceptions (`".implode("`,`", $columns)."`) VALUES ".implode(",", $values)." ON DUPLICATE KEY UPDATE error_uuid=error_uuid";

        $pdo->beginTransaction();

        try {

            $pdo->prepare($sql)->execute($bindings);
            $pdo->commit();

        }catch(Throwable $failure) {

            if($pdo->inTransaction()) $pdo->rollBack();

            throw $failure;

        }

    }

    public function prune(array $destination, int $days, int $limit): int {

        $statement = $this->connection($destination)->prepare("DELETE FROM http_exceptions WHERE occurred_at < ? ORDER BY occurred_at,id LIMIT ".max(1, min(10000, $limit)));
        $statement->execute([gmdate("Y-m-d H:i:s", time() - max(1, $days) * 86400)]);

        return $statement->rowCount();

    }

    /** Traverses only registry metadata, in fixed batches, without changing application tenant context. */
    public function destinations(int $afterId = -1): iterable {

        if($afterId < 0) yield ["type" => "central", "tenant_uuid" => null, "registry_id" => 0];

        $registry = $this->connection(["type" => "central", "tenant_uuid" => null]);
        $lastId = max(0, $afterId);

        do {

            $statement = $registry->prepare("SELECT id,public_id FROM tenant_databases WHERE id > ? ORDER BY id LIMIT 100");
            $statement->execute([$lastId]);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

            foreach($rows as $row) {

                $lastId = (int) $row["id"];

                if(Str::isUuid($row["public_id"])) yield ["type" => "tenant", "tenant_uuid" => strtolower($row["public_id"]), "registry_id" => $lastId];

            }

        }while(count($rows) === 100);

    }

    protected function connection(array $destination): PDO {

        $type = $destination["type"] ?? null;

        if($type !== "central" && ($type !== "tenant" || !Str::isUuid($destination["tenant_uuid"] ?? ""))) throw new RuntimeException("invalid_error_destination");

        $key = $type === "central" ? "central" : strtolower($destination["tenant_uuid"]);

        if(isset($this->connections[$key])) return $this->connections[$key];

        $connectionName = (string) config($type === "central" ? "tenancy.landlord_connection" : "tenancy.tenant_connection", $type === "central" ? "landlord" : "tenant");
        $settings = config("database.connections.".$connectionName);

        if(!is_array($settings)) throw new RuntimeException("missing_error_connection");

        $settings = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration($settings);

        if($type === "tenant") {

            // A queued UUID is never a database name. Resolve only trusted landlord registry metadata.
            $registry = $this->connection(["type" => "central", "tenant_uuid" => null]);

            $statement = $registry->prepare("SELECT database_name FROM tenant_databases WHERE public_id=? LIMIT 1");
            $statement->execute([$destination["tenant_uuid"]]);
            $database = $statement->fetchColumn();

            if(!is_string($database) || preg_match("/^[a-zA-Z0-9_]+\$/D", $database) !== 1
                || (config("tenancy.enforce_database_prefix", true) && !str_starts_with($database, (string) config("tenancy.database_prefix", "blapos_tenant_")))) throw new RuntimeException("invalid_error_tenant_registry");

            $settings["database"] = $database;
            $settings["url"] = null;

        }

        // Reuse at most a bounded number of PDOs during a scheduled batch, never across HTTP requests.

        if(count($this->connections) >= 16) $this->connections = array_intersect_key($this->connections, ["central" => true]);

        return $this->connections[$key] = $this->connect($settings);

    }

    protected function connect(array $settings): PDO {

        return app(HttpErrorConnectionFactory::class)->connect($settings);

    }

    private function binaryUuid(string $uuid): string {

        if(!Str::isUuid($uuid)) throw new RuntimeException("invalid_error_uuid");

        return hex2bin(str_replace("-", "", $uuid));

    }

    private function validate(array $record): void {

        if(!Str::isUuid($record["uuid"] ?? "") || !is_int($record["status"] ?? null) || $record["status"] < 400 || $record["status"] > 599
            || !is_string($record["occurred_at"] ?? null) || preg_match("/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\$/D", $record["occurred_at"]) !== 1) throw new RuntimeException("invalid_error_record");

        foreach(["method" => 16, "route_name" => 160, "route_template" => 255, "exception_class" => 191, "source_file" => 255] as $field => $maximum) {

            $value = $record[$field] ?? null;

            if(($field === "method" && $value === null) || ($value !== null && (!is_string($value) || mb_strlen($value) > $maximum))) throw new RuntimeException("invalid_error_field");

        }

        if(isset($record["source_line"]) && (!is_int($record["source_line"]) || $record["source_line"] < 0 || $record["source_line"] > 4294967295)) throw new RuntimeException("invalid_error_line");

    }

}
