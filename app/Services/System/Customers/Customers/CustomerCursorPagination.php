<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Pagination\{Cursor, Paginator};
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{ValidationException};
use JsonException;

/** Opaque alphabetical boundary bound to the current tenant, actor and applied filters. */
final class CustomerCursorPagination {

    public static function paginate(Builder $query, array $filters, int $perPage, int $actorId, int $sessionVersion, ?string $token, ?callable $fetch = null, bool $identityOnly = false): CustomerCursorPaginator {

        $perPage = max(1, min(50, $perPage));
        $context = self::context($filters, $perPage, $actorId, $sessionVersion, $identityOnly);
        $decoded = self::decode($token, $context);
        $cursor = $decoded["cursor"];
        $previous = $cursor?->pointsToPreviousItems() ?? false;
        $direction = ($filters["sort_direction"] ?? null) === "desc" ? "desc" : "asc";
        if($previous) {
            $direction = $direction === "asc" ? "desc" : "asc";
        }
        $operator = $direction === "asc" ? ">" : "<";
        $query = (clone $query)->reorder()->orderBy("customers.name", $direction)->orderBy("customers.id", $direction);

        if($cursor !== null) {

            $query->where(fn($boundary) => $boundary
                ->where("customers.name", $operator, $cursor->parameter("name"))
                ->orWhere(fn($sameName) => $sameName->where("customers.name", $cursor->parameter("name"))->where("customers.id", $operator, $cursor->parameter("id"))));

        }

        $boundary = $cursor === null ? null : ["name" => $cursor->parameter("name"), "id" => $cursor->parameter("id")];
        $items = $fetch === null ? $query->limit($perPage + 1)->get() : $fetch($direction, $perPage + 1, $boundary);

        return new CustomerCursorPaginator($items, $perPage, $cursor, [
            "path" => Paginator::resolveCurrentPath(), "parameters" => ["name", "id"], "cursorName" => "cursor",
            "query" => array_filter($filters, fn($value) => $value !== null && $value !== "") + ["pagination" => "cursor", "per_page" => $perPage],
        ], $context, $decoded["expires"]);

    }

    public static function encode(Cursor $cursor, string $context, int $expires): string {

        return Crypt::encryptString(json_encode([
            "v" => 1, "context" => $context, "expires" => $expires,
            "name" => (string) $cursor->parameter("name"), "id" => (string) $cursor->parameter("id"), "next" => $cursor->pointsToNextItems(),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    }

    private static function context(array $filters, int $perPage, int $actorId, int $sessionVersion, bool $identityOnly = false): string {

        $context = [
            "tenant" => app(TenantContext::class)->cacheNamespace(), "actor" => $actorId, "session" => $sessionVersion,
            "filter_by" => $filters["filter_by"] ?? null, "word" => trim((string) ($filters["word"] ?? "")), "status" => $filters["status"] ?? "",
            "sort_by" => "name", "sort_direction" => ($filters["sort_direction"] ?? null) === "desc" ? "desc" : "asc",
            "per_page" => $perPage,
        ];
        if($identityOnly) $context["visibility"] = "identity";

        return hash("sha256", json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    }

    private static function decode(?string $token, string $context): array {

        if($token === null || $token === "") return ["cursor" => null, "expires" => time() + 3600];

        try {

            if(strlen($token) > 4096) throw self::invalid();
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);

        }catch(DecryptException|JsonException $failure) {

            throw self::invalid();

        }

        if(!is_array($payload) || ($payload["v"] ?? null) !== 1 || !is_string($payload["context"] ?? null)
            || !hash_equals($context, $payload["context"]) || !is_int($payload["expires"] ?? null) || $payload["expires"] < time()
            || !is_string($payload["name"] ?? null) || mb_strlen($payload["name"]) > 255
            || !is_string($payload["id"] ?? null) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $payload["id"])
            || (strlen($payload["id"]) === 20 && strcmp($payload["id"], "18446744073709551615") > 0)
            || !is_bool($payload["next"] ?? null)) throw self::invalid();

        return ["cursor" => new Cursor(["name" => $payload["name"], "id" => $payload["id"]], $payload["next"]), "expires" => $payload["expires"]];

    }

    private static function invalid(): ValidationException {

        return ValidationException::withMessages(["cursor" => ["La página de clientes cambió o venció. Vuelve a buscar."]]);

    }

}
