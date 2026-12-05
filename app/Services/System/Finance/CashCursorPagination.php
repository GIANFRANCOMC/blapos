<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Services\System\Tenancy\{TenantContext};
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Pagination\{Cursor, Paginator};
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{ValidationException};
use InvalidArgumentException;
use JsonException;

final class CashCursorPagination {

    private const DATES = [
        "sessions" => "opened_at",
        "registerSessions" => "opened_at",
        "registerMovements" => "occurred_at",
        "registerExpenses" => "expense_date",
        "movements" => "occurred_at",
        "miscExpenses" => "expense_date",
        "workspaceMovements" => "occurred_at",
        "workspaceExpenses" => "expense_date",
    ];

    private const FILTERS = [
        "sessions" => ["search", "branch_id", "cash_register_id", "user_id", "payment_method_id", "status", "date_from", "date_to"],
        "registerSessions" => ["search", "branch_id", "cash_register_id", "user_id", "payment_method_id", "status", "date_from", "date_to", "_scope"],
        "registerMovements" => ["search", "branch_id", "cash_register_id", "cash_session_id", "user_id", "payment_method_id", "movement_type", "date_from", "date_to", "_scope"],
        "registerExpenses" => ["search", "branch_id", "cash_register_id", "status", "date_from", "date_to", "_scope"],
        "movements" => ["search", "branch_id", "cash_register_id", "cash_session_id", "user_id", "payment_method_id", "movement_type", "date_from", "date_to"],
        "miscExpenses" => ["word", "branch_id", "status", "date_from", "date_to"],
        "workspaceMovements" => ["search", "branch_id", "cash_register_id", "cash_session_id", "user_id", "payment_method_id", "movement_type", "date_from", "date_to", "_scope"],
        "workspaceExpenses" => ["search", "branch_id", "status", "cash_source", "date_from", "date_to", "_scope"],
    ];

    public static function paginate(Builder $query, string $entity, array $filters, int $perPage, ?int $actorId, ?string $token = null, ?Closure $fetch = null): CashCursorPaginator {

        $perPage = max(1, min(100, $perPage));
        $date = self::dateColumn($entity);
        $filters = self::normalizedFilters($entity, $filters);
        $cursor = self::decode($token, $entity, $filters, $perPage, $actorId);
        $previous = $cursor?->pointsToPreviousItems() ?? false;
        $ascending = ($filters["sort_direction"] ?? null) === "asc";
        $direction = $ascending !== $previous ? "asc" : "desc";
        $operator = $direction === "asc" ? ">" : "<";
        $dateColumn = $query->getModel()->qualifyColumn($date);
        $idColumn = $query->getModel()->qualifyColumn("id");
        $query = (clone $query)->reorder()->orderBy($dateColumn, $direction)->orderBy($idColumn, $direction);

        if($cursor !== null) {

            $query->where(function($boundary) use ($cursor, $date, $dateColumn, $idColumn, $operator) {

                $boundary->where($dateColumn, $operator, $cursor->parameter($date))
                    ->orWhere(fn($sameDate) => $sameDate
                        ->where($dateColumn, $cursor->parameter($date))
                        ->where($idColumn, $operator, $cursor->parameter("id")));

            });

        }

        $parameters = $entity === "miscExpenses" ? $filters : ["filter" => $filters];

        if(in_array($entity, ["registerSessions", "registerMovements", "registerExpenses"], true)) {
            unset($parameters["filter"]["cash_register_id"], $parameters["filter"]["branch_id"], $parameters["filter"]["_scope"]);
        }
        unset($parameters["filter"]["_scope"]);

        $parameters["per_page"] = $perPage;

        if($fetch !== null) {

            $query = $fetch($query, $direction, $perPage + 1);

        }

        return new CashCursorPaginator($query->limit($perPage + 1)->get(), $perPage, $cursor, [
            "path" => Paginator::resolveCurrentPath(), "parameters" => [$date, "id"],
            "cursorName" => "cursor", "query" => $parameters,
        ], $entity, $filters, $actorId);

    }

    /** Build a signed boundary directly for internal reports and profiling; no OFFSET lookup is needed. */
    public static function encode(Cursor $cursor, string $entity, array $filters, int $perPage, ?int $actorId): string {

        $date = self::dateColumn($entity);
        $value = (string) $cursor->parameter($date);
        $id = (string) $cursor->parameter("id");

        if(!self::validBoundary($entity, $value, $id)) {

            throw new InvalidArgumentException("The cash cursor requires a valid SQL date and positive record ID.");

        }

        return Crypt::encryptString(json_encode([
            "v" => 1, "context" => self::context($entity, $filters, $perPage, $actorId),
            "date" => $value, "id" => $id, "next" => $cursor->pointsToNextItems(),
        ], JSON_THROW_ON_ERROR));

    }

    public static function dateColumn(string $entity): string {

        return self::DATES[$entity] ?? throw new InvalidArgumentException("Unknown cash cursor entity.");

    }

    private static function decode(?string $token, string $entity, array $filters, int $perPage, ?int $actorId): ?Cursor {

        if($token === null) {

            return null;

        }

        if(strlen($token) > 4096) {

            throw self::invalidCursor();

        }

        try {

            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);

        }catch(DecryptException|JsonException $exception) {

            throw self::invalidCursor();

        }

        if(!is_array($payload) || ($payload["v"] ?? null) !== 1
            || !is_string($payload["context"] ?? null)
            || !hash_equals(self::context($entity, $filters, $perPage, $actorId), $payload["context"])
            || !is_string($payload["date"] ?? null) || !is_string($payload["id"] ?? null)
            || !is_bool($payload["next"] ?? null)
            || !self::validBoundary($entity, $payload["date"], $payload["id"])) {

            throw self::invalidCursor();

        }

        return new Cursor([self::dateColumn($entity) => $payload["date"], "id" => $payload["id"]], $payload["next"]);

    }

    private static function context(string $entity, array $filters, int $perPage, ?int $actorId): string {

        return hash("sha256", json_encode([
            "tenant" => app(TenantContext::class)->cacheNamespace(), "actor" => $actorId,
            "entity" => $entity, "filters" => self::normalizedFilters($entity, $filters),
            "per_page" => max(1, min(100, $perPage)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    }

    private static function normalizedFilters(string $entity, array $filters): array {

        $normalized = ($filters["sort_direction"] ?? null) === "asc" ? ["sort_direction" => "asc"] : [];

        foreach(self::FILTERS[$entity] ?? [] as $key) {

            $value = $filters[$key] ?? null;

            if($value === null || $value === "") {

                continue;

            }

            $normalized[$key] = str_ends_with($key, "_id") ? (string) ((int) $value) : (string) $value;

            if($key === "word") {

                $normalized[$key] = trim($normalized[$key]);

            }

        }

        ksort($normalized);

        return $normalized;

    }

    private static function validBoundary(string $entity, string $date, string $id): bool {

        if(!preg_match("/\\A[1-9][0-9]{0,19}\\z/", $id)
            || (strlen($id) === 20 && strcmp($id, "18446744073709551615") > 0)) {

            return false;

        }

        $dateOnly = in_array($entity, ["miscExpenses", "registerExpenses", "workspaceExpenses"], true);
        $format = $dateOnly ? "!Y-m-d" : "!Y-m-d H:i:s";

        if(!preg_match($dateOnly ? "/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}\\z/" : "/\\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\\.[0-9]{1,6})?\\z/", $date)) {

            return false;

        }

        if(str_contains($date, ".")) {

            $format .= ".u";

        }

        $parsed = DateTimeImmutable::createFromFormat($format, $date);

        $errors = DateTimeImmutable::getLastErrors();

        return $parsed !== false && ($errors === false || ($errors["warning_count"] === 0 && $errors["error_count"] === 0));

    }

    private static function invalidCursor(): ValidationException {

        return ValidationException::withMessages([
            "cursor" => "La navegación ya no es válida. Vuelve al inicio del listado para continuar.",
        ]);

    }

}
